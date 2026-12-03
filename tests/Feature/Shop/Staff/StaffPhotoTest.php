<?php

declare(strict_types=1);

use App\Livewire\Shop\Staff\EditStaffMember;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    $this->shop = Shop::factory()->active()->create();
    $this->owner = ShopMember::factory()->for($this->shop)->owner()->create()->user;
    $this->member = ShopMember::factory()->for($this->shop)->staff()->create(['display_name' => 'Luca']);
});

it('uploads a square avatar, replaces it deleting the old file, and removes it', function () {
    $component = Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->member])
        ->set('photo', UploadedFile::fake()->image('luca.jpg', 900, 600))
        ->assertHasNoErrors()
        ->assertSet('photo', null);

    $first = $this->member->fresh()->photo_path;

    expect($first)->toStartWith('shops/'.strtolower($this->shop->ulid).'/staff/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($first);
    $info = getimagesizefromstring((string) Storage::disk('public')->get($first));
    expect([$info[0], $info[1], $info['mime']])->toBe([512, 512, 'image/webp']);

    $component->set('photo', UploadedFile::fake()->image('luca2.png', 600, 600))->assertHasNoErrors();
    $second = $this->member->fresh()->photo_path;

    expect($second)->not->toBe($first);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    $component->call('removePhoto');

    expect($this->member->fresh()->photo_path)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

it('rejects files that are not images', function () {
    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->member])
        ->set('photo', UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'))
        ->assertHasErrors('photo');

    expect($this->member->fresh()->photo_path)->toBeNull();
});

it('is owner only: a demoted owner cannot change photos from an open page', function () {
    $component = Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->member]);

    $this->shop->members()->where('user_id', $this->owner->id)->update(['role' => 'staff']);

    $component->set('photo', UploadedFile::fake()->image('x.jpg', 100, 100))->assertForbidden();
    expect($this->member->fresh()->photo_path)->toBeNull();
});

it('cannot target a member of another shop (locked id, scoped lookup)', function () {
    $otherShop = Shop::factory()->active()->create();
    ShopMember::factory()->for($otherShop)->owner()->create();
    $foreign = ShopMember::factory()->for($otherShop)->staff()->create(['photo_path' => 'shops/x/staff/keep.webp']);

    Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $otherShop, 'member' => $foreign])
        ->assertForbidden();

    $component = Livewire::actingAs($this->owner)
        ->test(EditStaffMember::class, ['shop' => $this->shop, 'member' => $this->member]);

    expect(fn () => $component->set('memberId', $foreign->id))->toThrow(Exception::class);

    expect($foreign->fresh()->photo_path)->toBe('shops/x/staff/keep.webp');
});
