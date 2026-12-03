<?php

declare(strict_types=1);

use App\Domain\Branding\AccentColor;
use App\Livewire\Shop\Settings\Branding;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopPhoto;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->staff = ShopMember::factory()->for($this->shop)->staff()->create()->user;
});

/**
 * @return array{0: int, 1: int, 2: string}
 */
function brandingImageInfo(?string $path): array
{
    expect($path)->not->toBeNull();
    Storage::disk('public')->assertExists((string) $path);
    $info = getimagesizefromstring((string) Storage::disk('public')->get((string) $path));

    return [$info[0], $info[1], $info['mime']];
}

it('uploads a resized logo and deletes the old one on replace', function () {
    $component = Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('logo', UploadedFile::fake()->image('logo.png', 1000, 800))
        ->assertHasNoErrors()
        ->assertSet('logo', null);

    $first = $this->shop->fresh()->logo_path;

    expect($first)->toStartWith('shops/'.strtolower($this->shop->ulid).'/logo/')
        ->and(brandingImageInfo($first))->toBe([512, 410, 'image/webp']);

    $component->set('logo', UploadedFile::fake()->image('logo2.jpg', 300, 300))->assertHasNoErrors();

    $second = $this->shop->fresh()->logo_path;

    expect($second)->not->toBe($first)
        ->and(brandingImageInfo($second))->toBe([300, 300, 'image/webp']);
    Storage::disk('public')->assertMissing($first);

    $component->call('removeLogo');

    expect($this->shop->fresh()->logo_path)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

it('uploads a cover cropped to 1600x600', function () {
    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('cover', UploadedFile::fake()->image('cover.jpg', 1200, 900))
        ->assertHasNoErrors();

    expect(brandingImageInfo($this->shop->fresh()->cover_path))->toBe([1600, 600, 'image/webp']);
});

it('rejects non-images, unsupported types and files over 5 MB', function (UploadedFile $file) {
    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('logo', $file)
        ->assertHasErrors('logo');

    expect($this->shop->fresh()->logo_path)->toBeNull();
})->with([
    'pdf' => fn () => UploadedFile::fake()->create('logo.pdf', 100, 'application/pdf'),
    'gif' => fn () => UploadedFile::fake()->image('logo.gif', 10, 10),
    'too big' => fn () => UploadedFile::fake()->image('logo.jpg', 10, 10)->size(6000),
]);

it('saves the accent colour and previews the fallback when contrast is too low', function () {
    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('accentColor', '#ffd400')
        ->assertSee(__('settings.branding.accent_fallback', ['ratio' => '1,43']))
        ->assertSee('background-color: '.AccentColor::FALLBACK, false)
        ->set('accentColor', '#1e3a8a')
        ->assertDontSee(__('settings.branding.accent_fallback', ['ratio' => '1,43']))
        ->assertSee('background-color: #1E3A8A', false)
        ->call('saveAccent')
        ->assertHasNoErrors()
        ->assertSet('accentColor', '#1E3A8A');

    expect($this->shop->fresh()->accent_color)->toBe('#1E3A8A');
});

it('validates and resets the accent colour', function () {
    $this->shop->forceFill(['accent_color' => '#1E3A8A'])->save();

    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('accentColor', 'red')
        ->call('saveAccent')
        ->assertHasErrors('accentColor')
        ->call('resetAccent')
        ->assertSet('accentColor', '');

    expect($this->shop->fresh()->accent_color)->toBeNull();
});

it('adds gallery photos resized to 1600 on the long side', function () {
    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('photos', [
            UploadedFile::fake()->image('a.jpg', 3200, 1600),
            UploadedFile::fake()->image('b.png', 800, 600),
        ])
        ->assertHasNoErrors()
        ->assertSet('photos', []);

    $photos = $this->shop->photos()->get();

    expect($photos)->toHaveCount(2)
        ->and($photos->pluck('sort_order')->all())->toBe([1, 2])
        ->and(brandingImageInfo($photos[0]->path))->toBe([1600, 800, 'image/webp'])
        ->and(brandingImageInfo($photos[1]->path))->toBe([800, 600, 'image/webp']);
});

it('enforces the gallery limit of 10 server-side', function () {
    ShopPhoto::factory()->for($this->shop)->count(9)->create();

    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('photos', [
            UploadedFile::fake()->image('a.jpg', 10, 10),
            UploadedFile::fake()->image('b.jpg', 10, 10),
        ])
        ->assertHasErrors('photos');

    expect($this->shop->photos()->count())->toBe(9)
        ->and(Storage::disk('public')->allFiles())->toBe([]);

    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('photos', [UploadedFile::fake()->image('a.jpg', 10, 10)])
        ->assertHasNoErrors()
        ->assertSee(__('settings.branding.gallery_full'));

    expect($this->shop->photos()->count())->toBe(10);
});

it('rejects more than 10 photos in one go', function () {
    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set('photos', array_map(fn (int $i) => UploadedFile::fake()->image("p{$i}.jpg", 10, 10), range(1, 11)))
        ->assertHasErrors('photos');

    expect($this->shop->photos()->count())->toBe(0);
});

it('edits captions, reorders and deletes photos', function () {
    Storage::disk('public')->put('shops/x/gallery/c.webp', 'x');
    [$a, $b, $c] = [
        ShopPhoto::factory()->for($this->shop)->create(['sort_order' => 0, 'caption' => null]),
        ShopPhoto::factory()->for($this->shop)->create(['sort_order' => 1, 'caption' => null]),
        ShopPhoto::factory()->for($this->shop)->create(['sort_order' => 2, 'caption' => null, 'path' => 'shops/x/gallery/c.webp']),
    ];

    $component = Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set("captions.{$a->id}", '  La nostra sala  ')
        ->call('saveCaption', $a->id)
        ->assertHasNoErrors();

    expect($a->fresh()->caption)->toBe('La nostra sala');

    $component->call('movePhoto', $c->id, 'up');
    expect($this->shop->photos()->pluck('id')->all())->toBe([$a->id, $c->id, $b->id]);

    $component->call('movePhoto', $a->id, 'up'); // already first: no-op
    $component->call('movePhoto', $a->id, 'down');
    expect($this->shop->photos()->pluck('id')->all())->toBe([$c->id, $a->id, $b->id]);

    $component->call('deletePhoto', $c->id);
    expect(ShopPhoto::find($c->id))->toBeNull();
    Storage::disk('public')->assertMissing('shops/x/gallery/c.webp');
});

it('validates caption length', function () {
    $photo = ShopPhoto::factory()->for($this->shop)->create();

    Livewire::actingAs($this->owner)
        ->test(Branding::class, ['shop' => $this->shop])
        ->set("captions.{$photo->id}", str_repeat('a', 151))
        ->call('saveCaption', $photo->id)
        ->assertHasErrors("captions.{$photo->id}");
});

it('re-authorises every branding action', function (string $method, array $params) {
    $photo = ShopPhoto::factory()->for($this->shop)->create();
    $params = array_map(fn ($p) => $p === 'PHOTO' ? $photo->id : $p, $params);

    $component = Livewire::actingAs($this->owner)->test(Branding::class, ['shop' => $this->shop]);

    $this->actingAs($this->staff);

    $component->call($method, ...$params)->assertForbidden();

    expect(ShopPhoto::find($photo->id))->not->toBeNull();
})->with([
    ['removeLogo', []],
    ['removeCover', []],
    ['saveAccent', []],
    ['resetAccent', []],
    ['saveCaption', ['PHOTO']],
    ['movePhoto', ['PHOTO', 'up']],
    ['deletePhoto', ['PHOTO']],
]);

it('re-authorises uploads', function () {
    $component = Livewire::actingAs($this->owner)->test(Branding::class, ['shop' => $this->shop]);

    $this->actingAs($this->staff);

    $component->set('logo', UploadedFile::fake()->image('logo.png', 10, 10))->assertForbidden();

    expect($this->shop->fresh()->logo_path)->toBeNull();
});
