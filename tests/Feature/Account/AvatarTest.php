<?php

declare(strict_types=1);

use App\Actions\Account\DeleteAccount;
use App\Actions\Account\ExportUserData;
use App\Actions\Account\UpdateAvatar;
use App\Actions\Admin\DeleteUser;
use App\Domain\CustomerBooking\BookingCatalog;
use App\Livewire\Account\AvatarForm;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');

    $this->user = User::factory()->create(['first_name' => 'Giulia', 'last_name' => 'Bianchi']);
});

it('shows the avatar card with initials on the profile page', function () {
    $this->actingAs($this->user)
        ->get(route('account.profile'))
        ->assertOk()
        ->assertSeeLivewire(AvatarForm::class)
        ->assertSee(__('account.avatar.title'))
        ->assertSee(__('account.avatar.choose'))
        ->assertSee('GB')
        ->assertDontSee(__('account.avatar.remove'));
});

it('uploads a square avatar, replaces it deleting the old file, and removes it', function () {
    $component = Livewire::actingAs($this->user)
        ->test(AvatarForm::class)
        ->set('avatar', UploadedFile::fake()->image('me.jpg', 900, 600))
        ->assertHasNoErrors()
        ->assertSet('avatar', null)
        ->assertDispatched('toast');

    $first = $this->user->fresh()->avatar_path;

    expect($first)->toStartWith(UpdateAvatar::DIRECTORY.'/')->toEndWith('.webp');
    Storage::disk('public')->assertExists($first);
    $info = getimagesizefromstring((string) Storage::disk('public')->get($first));
    expect([$info[0], $info[1], $info['mime']])->toBe([512, 512, 'image/webp']);

    $component->assertSee(__('account.avatar.replace'))->assertSee(__('account.avatar.remove'));

    $component->set('avatar', UploadedFile::fake()->image('me2.png', 600, 600))->assertHasNoErrors();
    $second = $this->user->fresh()->avatar_path;

    expect($second)->not->toBe($first);
    Storage::disk('public')->assertMissing($first);
    Storage::disk('public')->assertExists($second);

    $component->call('removeAvatar')->assertDispatched('toast');

    expect($this->user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($second);
});

it('rejects files that are not images', function () {
    Livewire::actingAs($this->user)
        ->test(AvatarForm::class)
        ->set('avatar', UploadedFile::fake()->create('cv.pdf', 100, 'application/pdf'))
        ->assertHasErrors('avatar');

    expect($this->user->fresh()->avatar_path)->toBeNull();
    expect(Storage::disk('public')->allFiles(UpdateAvatar::DIRECTORY))->toBeEmpty();
});

it('rejects images larger than 5 MB', function () {
    Livewire::actingAs($this->user)
        ->test(AvatarForm::class)
        ->set('avatar', UploadedFile::fake()->image('big.jpg', 800, 800)->size(6000))
        ->assertHasErrors('avatar');

    expect($this->user->fresh()->avatar_path)->toBeNull();
});

it('only ever changes the signed-in user', function () {
    $other = User::factory()->create();
    $other->forceFill(['avatar_path' => 'avatars/keep.webp'])->save();
    Storage::disk('public')->put('avatars/keep.webp', 'x');

    Livewire::actingAs($this->user)
        ->test(AvatarForm::class)
        ->set('avatar', UploadedFile::fake()->image('me.jpg', 300, 300))
        ->call('removeAvatar');

    expect($other->fresh()->avatar_path)->toBe('avatars/keep.webp');
    Storage::disk('public')->assertExists('avatars/keep.webp');
});

it('is not fillable from request input', function () {
    $this->user->fill(['avatar_path' => 'avatars/evil.webp']);

    expect($this->user->avatar_path)->toBeNull();
});

it('shows the avatar in the public header and in the shop account menu, with initials as fallback', function () {
    $this->actingAs($this->user)->get(route('home'))
        ->assertOk()
        ->assertSee('data-test="account-avatar"', false)
        ->assertSee('GB');

    app(UpdateAvatar::class)->handle($this->user, UploadedFile::fake()->image('me.jpg', 300, 300));
    $url = $this->user->fresh()->avatarUrl();

    $this->actingAs($this->user->fresh())->get(route('home'))->assertOk()->assertSee($url, false);

    $shop = Shop::factory()->active()->create();
    ShopMember::factory()->for($shop)->owner()->create(['user_id' => $this->user->id]);

    $this->actingAs($this->user->fresh())
        ->get(route('shop.dashboard', ['shop' => $shop->slug]))
        ->assertOk()
        ->assertSee($url, false);
});

it('deletes the file and clears the column when the account is deleted', function () {
    app(UpdateAvatar::class)->handle($this->user, UploadedFile::fake()->image('me.jpg', 300, 300));
    $path = $this->user->fresh()->avatar_path;
    Storage::disk('public')->assertExists($path);

    expect(app(DeleteAccount::class)->handle($this->user))->toBeTrue();

    expect(User::withTrashed()->find($this->user->id)->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

it('deletes the file when a Super Admin deletes the user', function () {
    $admin = User::factory()->create();
    $admin->forceFill(['is_super_admin' => true])->save();

    app(UpdateAvatar::class)->handle($this->user, UploadedFile::fake()->image('me.jpg', 300, 300));
    $path = $this->user->fresh()->avatar_path;

    expect(app(DeleteUser::class)->handle($this->user, $admin))->toBeTrue();

    expect(User::withTrashed()->find($this->user->id)->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});

it('keeps the file when the deletion is refused (last owner)', function () {
    $shop = Shop::factory()->active()->create();
    ShopMember::factory()->for($shop)->owner()->create(['user_id' => $this->user->id]);
    app(UpdateAvatar::class)->handle($this->user, UploadedFile::fake()->image('me.jpg', 300, 300));
    $path = $this->user->fresh()->avatar_path;

    expect(fn () => app(DeleteAccount::class)->handle($this->user))->toThrow(ValidationException::class);

    expect($this->user->fresh()->avatar_path)->toBe($path);
    Storage::disk('public')->assertExists($path);
});

it('says in the data export whether an avatar exists, without the image', function () {
    expect(app(ExportUserData::class)->handle($this->user)['profile']['has_avatar'])->toBeFalse();

    app(UpdateAvatar::class)->handle($this->user, UploadedFile::fake()->image('me.jpg', 300, 300));
    $export = app(ExportUserData::class)->handle($this->user->fresh());

    expect($export['profile']['has_avatar'])->toBeTrue()
        ->and(json_encode($export))->not->toContain(UpdateAvatar::DIRECTORY.'/');
});

describe('staff photo fallback', function () {
    beforeEach(function () {
        $this->shop = Shop::factory()->published()->create();
        $this->owner = ShopMember::factory()->for($this->shop)->owner()->create();
        $this->member = ShopMember::factory()->for($this->shop)->staff()->create([
            'user_id' => $this->user->id, 'display_name' => 'Giulia',
        ]);
        $this->user->forceFill(['avatar_path' => 'avatars/giulia.webp'])->save();
        $this->avatarUrl = Storage::disk('public')->url('avatars/giulia.webp');
    });

    it('uses the linked user\'s avatar when the member has no photo, the member photo otherwise', function () {
        expect($this->member->fresh()->photoUrl())->toBe($this->avatarUrl);

        $this->member->forceFill(['photo_path' => 'shops/x/staff/own.webp'])->save();
        expect($this->member->fresh()->photoPath())->toBe('shops/x/staff/own.webp');

        $withoutLogin = ShopMember::factory()->for($this->shop)->staff()->withoutLogin()->create();
        expect($withoutLogin->photoUrl())->toBeNull();
    });

    it('shows the fallback on the public shop page, the staff list and the booking wizard', function () {
        $this->get(route('shops.show', $this->shop))->assertOk()->assertSee($this->avatarUrl, false);

        $this->actingAs($this->owner->user)
            ->get(route('shop.staff.index', ['shop' => $this->shop]))
            ->assertOk()
            ->assertSee($this->avatarUrl, false);

        $service = Service::factory()->for($this->shop)->create();
        $service->staff()->attach($this->member->id, ['shop_id' => $this->shop->id]);

        $eligible = app(BookingCatalog::class)->eligibleMembers($this->shop, $service);
        expect($eligible->firstWhere('id', $this->member->id)?->photoUrl())->toBe($this->avatarUrl);
    });

    it('drops the fallback once the user deletes the account', function () {
        app(DeleteAccount::class)->handle($this->user);

        expect($this->member->fresh()->photoUrl())->toBeNull();
        $this->get(route('shops.show', $this->shop))->assertOk()->assertDontSee($this->avatarUrl, false);
    });
});
