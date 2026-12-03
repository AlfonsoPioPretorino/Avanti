<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Settings;

use App\Actions\Shop\AddShopPhotos;
use App\Actions\Shop\DeleteShopPhoto;
use App\Actions\Shop\MoveShopPhoto;
use App\Actions\Shop\UpdateAccentColor;
use App\Actions\Shop\UpdateShopImage;
use App\Actions\Shop\UpdateShopPhoto;
use App\Domain\Branding\AccentColor;
use App\Domain\Media\ImageProcessor;
use App\Domain\Media\ImageVariant;
use App\Models\ShopPhoto;
use Illuminate\Contracts\View\View;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Logo, cover, accent colour and gallery. Uploads are processed as soon as the file is chosen.
 * Photo ids come from the client: they are always resolved through `$this->shop->photos()` (another
 * shop's id → 404) and authorised with ShopPhotoPolicy.
 */
final class Branding extends SettingsPage
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $logo = null;

    public ?TemporaryUploadedFile $cover = null;

    /** @var array<int, TemporaryUploadedFile> */
    public array $photos = [];

    public string $accentColor = '';

    /** @var array<int, string> photo id => caption */
    public array $captions = [];

    protected function fillForm(): void
    {
        $this->accentColor = (string) $this->shop->accent_color;
        $this->loadCaptions();
    }

    public function updatedLogo(): void
    {
        $this->storeImage('logo', ImageVariant::Logo, __('settings.branding.logo_saved'));
    }

    public function updatedCover(): void
    {
        $this->storeImage('cover', ImageVariant::Cover, __('settings.branding.cover_saved'));
    }

    public function removeLogo(): void
    {
        $this->authorizeAction();

        app(UpdateShopImage::class)->handle($this->shop, ImageVariant::Logo, null);
        $this->saved(__('settings.branding.logo_removed'));
    }

    public function removeCover(): void
    {
        $this->authorizeAction();

        app(UpdateShopImage::class)->handle($this->shop, ImageVariant::Cover, null);
        $this->saved(__('settings.branding.cover_removed'));
    }

    public function saveAccent(): void
    {
        $this->authorizeAction();

        $this->accentColor = trim($this->accentColor);
        $this->validate(['accentColor' => ['nullable', 'regex:/^#?[0-9A-Fa-f]{6}$/']]);

        app(UpdateAccentColor::class)->handle($this->shop, $this->accentColor === '' ? null : $this->accentColor);

        $this->accentColor = (string) $this->shop->accent_color;
        $this->saved(__('settings.branding.accent_saved'));
    }

    public function resetAccent(): void
    {
        $this->authorizeAction();

        app(UpdateAccentColor::class)->handle($this->shop, null);

        $this->accentColor = '';
        $this->saved(__('settings.branding.accent_saved'));
    }

    public function updatedPhotos(): void
    {
        $this->authorizeAction();

        $this->validate([
            'photos' => ['required', 'array', 'max:'.ShopPhoto::MAX_PER_SHOP],
            'photos.*' => ImageProcessor::uploadRules(),
        ]);

        try {
            app(AddShopPhotos::class)->handle($this->shop, array_values($this->photos), 'photos');
        } finally {
            $this->photos = [];
        }

        $this->loadCaptions();
        $this->saved(__('settings.branding.photos_added'));
    }

    public function saveCaption(int $photoId): void
    {
        $photo = $this->findPhoto($photoId, 'update');

        $this->validate(['captions.'.$photoId => ['nullable', 'string', 'max:150']]);

        app(UpdateShopPhoto::class)->handle($photo, $this->captions[$photoId] ?? null);
        $this->saved(__('settings.branding.caption_saved'));
    }

    public function movePhoto(int $photoId, string $direction): void
    {
        $photo = $this->findPhoto($photoId, 'update');

        app(MoveShopPhoto::class)->handle($photo, $direction === 'up');
        $this->loadCaptions();
    }

    public function deletePhoto(int $photoId): void
    {
        $photo = $this->findPhoto($photoId, 'delete');

        app(DeleteShopPhoto::class)->handle($photo);

        $this->loadCaptions();
        $this->saved(__('settings.branding.photo_deleted'));
    }

    public function render(): View
    {
        $accent = AccentColor::normalise($this->accentColor);
        $images = app(ImageProcessor::class);
        $photos = $this->shop->photos()->get();

        return $this->page('livewire.shop.settings.branding', __('settings.tabs.branding'), [
            'logoUrl' => $images->url($this->shop->logo_path),
            'coverUrl' => $images->url($this->shop->cover_path),
            'photoList' => $photos,
            'remaining' => max(0, ShopPhoto::MAX_PER_SHOP - $photos->count()),
            'maxPhotos' => ShopPhoto::MAX_PER_SHOP,
            'accentPreview' => AccentColor::effective($accent),
            'accentFallback' => $accent !== null && ! AccentColor::isAccessible($accent),
            'accentRatio' => $accent !== null ? AccentColor::contrastRatio($accent) : null,
            'accentPicker' => $accent ?? AccentColor::FALLBACK,
        ]);
    }

    private function storeImage(string $property, ImageVariant $variant, string $message): void
    {
        $this->authorizeAction();

        $this->validate([$property => ['required', ...ImageProcessor::uploadRules()]]);

        $file = $this->{$property};

        try {
            app(UpdateShopImage::class)->handle($this->shop, $variant, $file);
        } finally {
            $this->{$property} = null;
        }

        $this->saved($message);
    }

    private function findPhoto(int $photoId, string $ability): ShopPhoto
    {
        $this->authorizeAction();

        $photo = $this->shop->photos()->findOrFail($photoId);

        $this->authorize($ability, $photo);

        return $photo;
    }

    private function loadCaptions(): void
    {
        $this->captions = $this->shop->photos()->pluck('caption', 'id')
            ->map(fn (?string $caption): string => (string) $caption)
            ->all();
    }
}
