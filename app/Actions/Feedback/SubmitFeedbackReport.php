<?php

declare(strict_types=1);

namespace App\Actions\Feedback;

use App\Domain\Feedback\AppVersion;
use App\Domain\Feedback\BrowserTrail;
use App\Domain\Feedback\ServerTrail;
use App\Domain\Feedback\TrailRedactor;
use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use App\Domain\Tenancy\Impersonation;
use App\Enums\FeedbackReporterRole;
use App\Enums\FeedbackType;
use App\Enums\ShopRole;
use App\Models\FeedbackReport;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Stores a pilot feedback report (docs/10-PILOT-FEEDBACK.md §2–6).
 *
 * - Refused (404) when the feature is off.
 * - Rate limit per IP: `avanti.feedback.per_hour` / `per_day` successful reports; over → ValidationException on
 *   `report` (shown above the form) with the minutes to wait.
 * - Guests give a name (required) and optionally an email; logged-in users' name and email come from the account.
 * - Role: Super Admin → admin; on a shop page with an active membership (re-checked here) → owner/staff, and the
 *   shop is attached; logged in → user; else guest.
 * - Context: page URL (same-origin path, redacted), user agent, viewport, language, app version.
 * - Trails (server from the session, browser validated by BrowserTrail) only when `include_trail` is true.
 * - Screenshot: re-encoded to WebP (long side ≤ 1600, EXIF stripped) on the private disk under `feedback/`.
 */
final class SubmitFeedbackReport
{
    public const int NAME_MAX = 100;

    public const int EMAIL_MAX = 255;

    public const int DESCRIPTION_MIN = 10;

    public const int DESCRIPTION_MAX = 2000;

    private const int USER_AGENT_MAX = 512;

    public function __construct(
        private readonly ServerTrail $serverTrail,
        private readonly BrowserTrail $browserTrail,
        private readonly TrailRedactor $redactor,
        private readonly Impersonation $impersonation,
    ) {}

    /**
     * @param  array{type?: mixed, description?: mixed, name?: mixed, email?: mixed, include_trail?: mixed}  $input
     * @param  int|null  $shopId  the shop of the page the widget was rendered on (membership re-checked)
     * @param  mixed  $browserTrail  untrusted list of browser events
     * @param  mixed  $context  untrusted {url, viewport, language}
     *
     * @throws ValidationException
     */
    public function handle(
        Request $request,
        ?User $user,
        array $input,
        ?int $shopId = null,
        ?UploadedFile $screenshot = null,
        mixed $browserTrail = [],
        mixed $context = [],
    ): FeedbackReport {
        abort_unless(ServerTrail::enabled(), 404);

        $this->ensureNotRateLimited($request);

        $data = $this->validate($input, $user, $screenshot);

        $this->hitRateLimiter($request);

        $member = $this->membership($user, $shopId);
        $context = is_array($context) ? $context : [];
        $includeTrail = (bool) $data['include_trail'];
        $host = $request->getHost();

        $report = (new FeedbackReport)->forceFill([
            'type' => FeedbackType::from($data['type']),
            'description' => $data['description'],
            'reporter_name' => $user !== null ? mb_substr($user->full_name, 0, self::NAME_MAX) : $data['name'],
            'reporter_email' => $user !== null ? mb_substr((string) $user->email, 0, self::EMAIL_MAX) : $data['email'],
            'user_id' => $user?->id,
            'reporter_role' => $this->role($user, $member),
            'shop_id' => $member?->shop_id,
            'page_url' => $this->redactor->sameOriginPath($context['url'] ?? null, $host),
            'user_agent' => $this->userAgent($request),
            'viewport' => $this->matching($context['viewport'] ?? null, '/^\d{2,5}x\d{2,5}$/'),
            'language' => $this->matching($context['language'] ?? null, '/^[A-Za-z]{2,3}(-[A-Za-z0-9]{1,8}){0,3}$/', 20),
            'app_version' => AppVersion::current(),
            'include_trail' => $includeTrail,
            'server_trail' => $includeTrail ? $this->serverTrail->get($request->hasSession() ? $request->session() : session()->driver()) : null,
            'browser_trail' => $includeTrail ? $this->browserTrail->sanitise($browserTrail, $host) : null,
        ]);

        if ($screenshot !== null) {
            $report->screenshot_path = (new ImageProcessor(FeedbackReport::DISK))->store($screenshot, 'feedback', ImageVariant::Gallery);
        }

        $report->save();

        return $report;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{type: string, description: string, name: ?string, email: ?string, include_trail: bool}
     *
     * @throws ValidationException
     */
    private function validate(array $input, ?User $user, ?UploadedFile $screenshot): array
    {
        $values = [
            'type' => $input['type'] ?? FeedbackType::Bug->value,
            'description' => is_string($input['description'] ?? null) ? trim($input['description']) : ($input['description'] ?? null),
            'name' => is_string($input['name'] ?? null) ? trim($input['name']) : ($input['name'] ?? null),
            'email' => is_string($input['email'] ?? null) ? trim($input['email']) : ($input['email'] ?? null),
            'include_trail' => $input['include_trail'] ?? true,
            'screenshot' => $screenshot,
        ];

        $rules = [
            'type' => ['required', 'string', Rule::enum(FeedbackType::class)],
            'description' => ['required', 'string', 'min:'.self::DESCRIPTION_MIN, 'max:'.self::DESCRIPTION_MAX],
            'include_trail' => ['boolean'],
            'screenshot' => ['nullable', 'file', ...ImageProcessor::uploadRules()],
        ];

        if ($user === null) {
            $rules['name'] = ['required', 'string', 'max:'.self::NAME_MAX];
            $rules['email'] = ['nullable', 'string', 'email', 'max:'.self::EMAIL_MAX];
        }

        $validated = Validator::make($values, $rules, [], __('feedback.attributes'))->validate();

        return [
            'type' => (string) $validated['type'],
            'description' => (string) $validated['description'],
            'name' => $user === null ? (string) $validated['name'] : null,
            'email' => $user === null && is_string($validated['email'] ?? null) && $validated['email'] !== '' ? $validated['email'] : null,
            'include_trail' => filter_var($validated['include_trail'] ?? true, FILTER_VALIDATE_BOOLEAN),
        ];
    }

    /**
     * The user's active membership in the page's shop (or a Super Admin's impersonation membership), if any.
     */
    private function membership(?User $user, ?int $shopId): ?ShopMember
    {
        if ($user === null || $shopId === null) {
            return null;
        }

        $shop = Shop::query()->find($shopId);

        if ($shop === null) {
            return null;
        }

        return $this->impersonation->membershipFor($user, $shop) ?? $user->membershipFor($shop);
    }

    private function role(?User $user, ?ShopMember $member): FeedbackReporterRole
    {
        return match (true) {
            $user === null => FeedbackReporterRole::Guest,
            $user->is_super_admin => FeedbackReporterRole::Admin,
            $member?->role === ShopRole::Owner => FeedbackReporterRole::Owner,
            $member?->role === ShopRole::Staff => FeedbackReporterRole::Staff,
            default => FeedbackReporterRole::User,
        };
    }

    private function userAgent(Request $request): ?string
    {
        $agent = trim((string) $request->userAgent());

        return $agent === '' ? null : mb_substr($agent, 0, self::USER_AGENT_MAX);
    }

    private function matching(mixed $value, string $pattern, int $max = 20): ?string
    {
        if (! is_string($value) || strlen($value) > $max) {
            return null;
        }

        return preg_match($pattern, $value) === 1 ? $value : null;
    }

    private function ensureNotRateLimited(Request $request): void
    {
        $wait = 0;

        foreach ($this->limits($request) as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                $wait = max($wait, RateLimiter::availableIn($key));
            }
        }

        if ($wait > 0) {
            $minutes = max(1, (int) ceil($wait / 60));

            throw ValidationException::withMessages([
                'report' => trans_choice('feedback.errors.too_many', $minutes, ['minutes' => $minutes]),
            ]);
        }
    }

    private function hitRateLimiter(Request $request): void
    {
        foreach ($this->limits($request) as [$key, , $decay]) {
            RateLimiter::hit($key, $decay);
        }
    }

    /**
     * @return list<array{0: string, 1: int, 2: int}> [key, max attempts, decay seconds]
     */
    private function limits(Request $request): array
    {
        $ip = (string) $request->ip();

        return [
            ['feedback-report:hour:'.$ip, max(1, (int) config('avanti.feedback.per_hour', 5)), 3600],
            ['feedback-report:day:'.$ip, max(1, (int) config('avanti.feedback.per_day', 20)), 86400],
        ];
    }
}
