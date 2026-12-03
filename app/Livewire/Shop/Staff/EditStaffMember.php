<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Staff;

use App\Actions\Staff\DeactivateStaffMember;
use App\Actions\Staff\ResendStaffInvitation;
use App\Actions\Staff\StaffDefaults;
use App\Actions\Staff\UpdateStaffMember;
use App\Actions\Staff\UpdateStaffPhoto;
use App\Domain\Media\ImageProcessor;
use App\Enums\ShopRole;
use App\Enums\StaffPermission;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * /gestione/{shop}/staff/{member}/modifica (owners only). The {member} binding is scoped to the
 * shop; each action reloads the member through the locked shop and re-authorises.
 */
#[Layout('components.layouts.shop')]
class EditStaffMember extends Component
{
    use WithFileUploads;

    #[Locked]
    public Shop $shop;

    #[Locked]
    public int $memberId;

    public string $display_name = '';

    public string $role = 'staff';

    /** @var list<string> */
    public array $permissions = [];

    public string $calendar_color = '#C2372E';

    public bool $is_bookable = true;

    public bool $is_active = true;

    public int|string $sort_order = 0;

    /** @var list<int|string> */
    public array $services = [];

    /** Staff photo: processed and stored as soon as it is chosen (see updatedPhoto()). */
    public ?TemporaryUploadedFile $photo = null;

    public function mount(Shop $shop, ShopMember $member): void
    {
        $this->authorize('update', $member);

        $this->shop = $shop;
        $this->memberId = $member->id;
        $this->fillFrom($member);
    }

    #[Computed]
    public function member(): ShopMember
    {
        return $this->shop->members()->with('user')->findOrFail($this->memberId);
    }

    /**
     * @return Collection<int, Service>
     */
    #[Computed]
    public function serviceOptions(): Collection
    {
        return $this->shop->services()->orderBy('sort_order')->orderBy('name')->get();
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function colorOptions(): array
    {
        return StaffDefaults::CALENDAR_COLORS;
    }

    public function save(UpdateStaffMember $action): void
    {
        $member = $this->loadMember();
        $this->authorize('update', $member);

        $action->handle($member, [
            'display_name' => $this->display_name,
            'role' => $this->role,
            'permissions' => $this->permissions,
            'calendar_color' => $this->calendar_color,
            'is_bookable' => $this->is_bookable,
            'is_active' => $this->is_active,
            'sort_order' => $this->sort_order === '' ? null : $this->sort_order,
            'services' => $this->services,
        ]);

        unset($this->member);
        $this->dispatch('toast', type: 'success', message: __('staff.toast.updated'));
    }

    /**
     * Stores the new photo (square avatar, WebP) under shops/{ulid}/staff and deletes the old file
     * only after the new one is saved.
     */
    public function updatedPhoto(): void
    {
        $member = $this->loadMember();
        $this->authorize('update', $member);

        $this->validate(['photo' => ['required', ...ImageProcessor::uploadRules()]]);

        /** @var TemporaryUploadedFile $file */
        $file = $this->photo;

        try {
            app(UpdateStaffPhoto::class)->handle($member, $file);
        } finally {
            $this->photo = null;
            unset($this->member);
        }

        $this->dispatch('toast', type: 'success', message: __('staff.photo.saved'));
    }

    public function removePhoto(UpdateStaffPhoto $action): void
    {
        $member = $this->loadMember();
        $this->authorize('update', $member);

        $action->handle($member, null);
        unset($this->member);

        $this->dispatch('toast', type: 'success', message: __('staff.photo.removed'));
    }

    public function resendInvitation(ResendStaffInvitation $action): void
    {
        $member = $this->loadMember();
        $this->authorize('update', $member);

        /** @var User $user */
        $user = auth()->user();
        $action->handle($member, $user);

        $this->dispatch('toast', type: 'success', message: __('staff.toast.invitation_resent'));
    }

    public function remove(DeactivateStaffMember $action): void
    {
        $member = $this->loadMember();
        $this->authorize('update', $member);

        $action->handle($member);

        session()->flash('toast', ['type' => 'success', 'message' => __('staff.toast.removed', ['name' => $member->display_name])]);
        $this->redirectRoute('shop.staff.index', ['shop' => $this->shop->slug]);
    }

    public function render(): View
    {
        return view('livewire.shop.staff.edit', [
            'photoUrl' => app(ImageProcessor::class)->url($this->member()->getAttribute('photo_path')),
            'roles' => ShopRole::cases(),
            'allPermissions' => StaffPermission::cases(),
        ])->layoutData([
            'title' => __('staff.edit.title'),
            'shopName' => $this->shop->name,
        ]);
    }

    private function loadMember(): ShopMember
    {
        return $this->shop->members()->findOrFail($this->memberId);
    }

    private function fillFrom(ShopMember $member): void
    {
        $this->display_name = $member->display_name;
        $this->role = $member->role->value;
        $this->permissions = $member->permissions?->map(fn (StaffPermission $p): string => $p->value)->values()->all() ?? [];
        $this->calendar_color = $member->calendar_color;
        $this->is_bookable = $member->is_bookable;
        $this->is_active = $member->is_active;
        $this->sort_order = $member->sort_order;
        $this->services = $member->services()->pluck('services.id')->map(fn (mixed $id): int => (int) $id)->all();
    }
}
