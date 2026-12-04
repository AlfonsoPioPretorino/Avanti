<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Actions\Account\UpdateAvatar;
use App\Domain\Media\ImageProcessor;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Profile picture card on /account/profilo. Acts only on the signed-in user (no id from the client);
 * the picture is processed and stored as soon as it is chosen (see updatedAvatar()).
 */
class AvatarForm extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $avatar = null;

    public function updatedAvatar(): void
    {
        $this->validate(['avatar' => ['required', ...ImageProcessor::uploadRules()]]);

        /** @var TemporaryUploadedFile $file */
        $file = $this->avatar;

        try {
            app(UpdateAvatar::class)->handle($this->user(), $file);
        } finally {
            $this->avatar = null;
        }

        $this->dispatch('toast', type: 'success', message: __('account.avatar.saved'));
    }

    public function removeAvatar(UpdateAvatar $action): void
    {
        $action->handle($this->user(), null);

        $this->dispatch('toast', type: 'success', message: __('account.avatar.removed'));
    }

    public function render(): View
    {
        $user = $this->user();

        return view('livewire.account.avatar-form', [
            'user' => $user,
            'hasMemberships' => $user->memberships()->exists(),
        ]);
    }

    private function user(): User
    {
        $user = auth()->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
