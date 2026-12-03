<?php

declare(strict_types=1);

namespace App\Livewire\Onboarding;

use App\Actions\Onboarding\CreateShop;
use App\Models\Category;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * /gestione/nuovo: first step of the onboarding (name, category, short description). Creates a draft
 * shop owned by the current user and continues in the wizard (App\Livewire\Shop\Onboarding\Wizard).
 */
class NewShop extends Component
{
    public string $name = '';

    public string $category_id = '';

    public string $description = '';

    public function save(CreateShop $action): void
    {
        /** @var User $user */
        $user = auth()->user();

        $shop = $action->handle($user, [
            'name' => $this->name,
            'category_id' => $this->category_id === '' ? null : $this->category_id,
            'description' => $this->description,
        ]);

        session()->flash('toast', ['type' => 'success', 'message' => __('onboarding.create.created', ['name' => $shop->name])]);
        $this->redirectRoute('shop.onboarding', ['shop' => $shop->slug, 'passo' => 2]);
    }

    public function render(): View
    {
        return view('livewire.onboarding.new-shop', [
            'categories' => Category::query()->ordered()->pluck('name', 'id')->all(),
        ])->layoutData(['title' => __('onboarding.create.title')]);
    }
}
