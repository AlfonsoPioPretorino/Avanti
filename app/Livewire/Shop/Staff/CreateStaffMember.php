<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Staff;

use App\Actions\Staff\CreateStaffWithoutLogin;
use App\Actions\Staff\InviteStaffMember;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * /gestione/{shop}/staff/nuovo: invite someone by e-mail, or add a staff member without login.
 */
#[Layout('components.layouts.shop')]
class CreateStaffMember extends Component
{
    #[Locked]
    public Shop $shop;

    /** 'invite' | 'without_login' */
    public string $mode = 'invite';

    public string $email = '';

    public string $display_name = '';

    public function mount(Shop $shop): void
    {
        $this->authorize('create', [ShopMember::class, $shop]);

        $this->shop = $shop;
    }

    public function save(InviteStaffMember $invite, CreateStaffWithoutLogin $createWithoutLogin): void
    {
        $this->authorize('create', [ShopMember::class, $this->shop]);

        if ($this->mode === 'without_login') {
            $member = $createWithoutLogin->handle($this->shop, ['display_name' => $this->display_name]);
            $message = __('staff.toast.created_without_login', ['name' => $member->display_name]);
        } else {
            /** @var User $user */
            $user = auth()->user();
            $member = $invite->handle($this->shop, $user, ['email' => $this->email, 'display_name' => $this->display_name]);
            $message = __('staff.toast.invited', ['email' => $member->getAttribute('invited_email')]);
        }

        session()->flash('toast', ['type' => 'success', 'message' => $message]);
        $this->redirectRoute('shop.staff.edit', ['shop' => $this->shop->slug, 'member' => $member->id]);
    }

    public function render(): View
    {
        return view('livewire.shop.staff.create')
            ->layoutData([
                'title' => __('staff.create.title'),
                'shopName' => $this->shop->name,
            ]);
    }
}
