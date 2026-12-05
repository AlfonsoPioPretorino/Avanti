<?php

declare(strict_types=1);

namespace App\Livewire\Feedback;

use App\Actions\Feedback\SubmitFeedbackReport;
use App\Domain\Feedback\ServerTrail;
use App\Domain\Feedback\TrailRedactor;
use App\Domain\Media\ImageProcessor;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\FeedbackType;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Pilot feedback: floating button + report form (docs/10-PILOT-FEEDBACK.md §3–4), included by the `public` and
 * `shop` layouts while `avanti.feedback.enabled` is on. Thin: everything is checked and stored by
 * App\Actions\Feedback\SubmitFeedbackReport.
 *
 * The browser trail and the page context ({url, viewport, language}) come from resources/js/feedback.js through
 * Alpine when sending. The shop of the page (CurrentShop) is captured at mount; the action re-checks the membership.
 * Its own calls never enter the server trail (ServerTrail::WIDGET_COMPONENT).
 */
class ReportWidget extends Component
{
    use WithFileUploads;

    public const string MODAL = 'feedback-report';

    #[Locked]
    public ?int $shopId = null;

    public string $type = 'bug';

    public string $description = '';

    public string $name = '';

    public string $email = '';

    /** @var TemporaryUploadedFile|null */
    public $screenshot = null;

    public bool $includeTrail = true;

    public function mount(CurrentShop $currentShop): void
    {
        $this->shopId = $currentShop->id();
    }

    public function updatedScreenshot(): void
    {
        $this->validateOnly(
            'screenshot',
            ['screenshot' => ['nullable', 'file', ...ImageProcessor::uploadRules()]],
            [],
            __('feedback.attributes'),
        );
    }

    public function removeScreenshot(): void
    {
        $this->screenshot?->delete();
        $this->screenshot = null;
        $this->resetValidation('screenshot');
    }

    /**
     * The server trail as it would be sent (preview "Cosa viene inviato?").
     *
     * @return list<array<string, mixed>>
     */
    #[Renderless]
    public function preview(): array
    {
        abort_unless(ServerTrail::enabled(), 404);

        return app(ServerTrail::class)->get(session()->driver());
    }

    /**
     * @param  array<mixed>  $browserTrail  untrusted, validated by the action
     * @param  array<mixed>  $context  untrusted {url, viewport, language}
     */
    public function send(array $browserTrail = [], array $context = []): void
    {
        $this->resetErrorBag();
        $user = auth()->user();

        app(SubmitFeedbackReport::class)->handle(
            request(),
            $user instanceof User ? $user : null,
            [
                'type' => $this->type,
                'description' => $this->description,
                'name' => $this->name,
                'email' => $this->email,
                'include_trail' => $this->includeTrail,
            ],
            $this->shopId,
            $this->screenshot instanceof TemporaryUploadedFile ? $this->screenshot : null,
            $browserTrail,
            $context,
        );

        $this->screenshot?->delete();
        $this->reset(['type', 'description', 'name', 'email', 'screenshot', 'includeTrail']);

        $this->dispatch('close-modal', name: self::MODAL);
        $this->dispatch('feedback-sent');
        $this->dispatch('toast', type: 'success', message: __('feedback.sent'));
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('livewire.feedback.report-widget', [
            'user' => $user instanceof User ? $user : null,
            'types' => collect(FeedbackType::cases())->mapWithKeys(fn (FeedbackType $type): array => [$type->value => $type->label()])->all(),
            'redactRoutes' => app(TrailRedactor::class)->templates(),
            'descriptionMax' => SubmitFeedbackReport::DESCRIPTION_MAX,
        ]);
    }
}
