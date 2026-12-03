<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Actions\Account\DeleteAccount;
use App\Actions\Account\ExportUserData;
use App\Http\Controllers\Controller;
use App\Models\User;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /account/privacy actions (GDPR): JSON data export and account deletion. Both re-check the current
 * password and are throttled per user (failed attempts count too). The logic lives in App\Actions\Account.
 */
final class AccountDataController extends Controller
{
    public const int EXPORTS_PER_HOUR = 3;

    public const int DELETE_ATTEMPTS_PER_HOUR = 5;

    public function export(Request $request, ExportUserData $export): StreamedResponse
    {
        $user = $this->user($request);
        $this->throttle('account-export:'.$user->id, self::EXPORTS_PER_HOUR, 'export_password', 'account.export.throttled');

        $request->validate(
            ['export_password' => ['required', 'string', 'current_password:web']],
            [],
            ['export_password' => __('account.export.password')],
        );

        $json = json_encode($export->handle($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        return response()->streamDownload(function () use ($json): void {
            echo $json;
        }, ExportUserData::filename(), [
            'Content-Type' => 'application/json; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function destroy(Request $request, DeleteAccount $delete): RedirectResponse
    {
        $user = $this->user($request);
        $this->throttle('account-delete:'.$user->id, self::DELETE_ATTEMPTS_PER_HOUR, 'delete_password', 'account.delete.throttled');

        $word = __('account.delete.confirmation_word');

        $request->validate([
            'delete_password' => ['required', 'string', 'current_password:web'],
            'delete_confirmation' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail) use ($word): void {
                if (! is_string($value) || Str::upper(trim($value)) !== $word) {
                    $fail(__('account.delete.confirmation_mismatch', ['word' => $word]));
                }
            }],
        ], [], [
            'delete_password' => __('account.delete.password'),
            'delete_confirmation' => __('account.delete.confirmation', ['word' => $word]),
        ]);

        $delete->handle($user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home')->with('toast', ['type' => 'success', 'message' => __('account.delete.done')]);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }

    /**
     * @throws ValidationException
     */
    private function throttle(string $key, int $maxPerHour, string $field, string $messageKey): void
    {
        if (RateLimiter::tooManyAttempts($key, $maxPerHour)) {
            throw ValidationException::withMessages([
                $field => __($messageKey, ['minutes' => max(1, (int) ceil(RateLimiter::availableIn($key) / 60))]),
            ]);
        }

        RateLimiter::hit($key, 3600);
    }
}
