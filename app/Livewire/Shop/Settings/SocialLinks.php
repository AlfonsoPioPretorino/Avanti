<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Actions\Shop\UpdateSocialLinks;
use App\Domain\Branding\SocialLinks as SocialLinkNormaliser;
use Closure;
use Illuminate\Contracts\View\View;

final class SocialLinks extends SettingsPage
{
    public string $instagram = '';

    public string $facebook = '';

    public string $tiktok = '';

    public string $whatsapp = '';

    protected function fillForm(): void
    {
        $links = $this->shop->social_links ?? [];

        foreach (SocialLinkNormaliser::NETWORKS as $network) {
            $this->{$network} = (string) ($links[$network] ?? '');
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    protected function rules(): array
    {
        $rules = [];

        foreach (SocialLinkNormaliser::NETWORKS as $network) {
            $rules[$network] = ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail) use ($network): void {
                if (SocialLinkNormaliser::normalise($network, is_string($value) ? $value : null) === null) {
                    $fail($network === 'whatsapp'
                        ? __('settings.validation.whatsapp')
                        : __('settings.validation.social', ['network' => __('settings.social.'.$network)]));
                }
            }];
        }

        return $rules;
    }

    public function save(): void
    {
        $this->authorizeAction();

        /** @var array<string, string|null> $data */
        $data = $this->validate();

        app(UpdateSocialLinks::class)->handle($this->shop, $data);

        $this->fillForm();
        $this->saved();
    }

    public function render(): View
    {
        return $this->page('livewire.shop.settings.social-links', __('settings.tabs.social'), [
            'networks' => SocialLinkNormaliser::NETWORKS,
        ]);
    }
}
