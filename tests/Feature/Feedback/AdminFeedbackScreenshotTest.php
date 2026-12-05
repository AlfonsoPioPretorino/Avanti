<?php

declare(strict_types=1);

use App\Models\FeedbackReport;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(FeedbackReport::DISK);
    Storage::disk(FeedbackReport::DISK)->put('feedback/shot.webp', 'WEBP-BYTES');
    $this->report = FeedbackReport::factory()->create(['screenshot_path' => 'feedback/shot.webp']);
    $this->url = '/admin/feedback/'.$this->report->ulid.'/screenshot';
});

it('is a plain route outside the Filament panel', function () {
    expect(route('admin.feedback.screenshot', $this->report, absolute: false))->toBe($this->url)
        ->and(Route::getRoutes()->match(Request::create($this->url))->getName())->toBe('admin.feedback.screenshot');
});

it('streams the screenshot to Super Admins, never cached', function () {
    $response = $this->actingAs(User::factory()->superAdmin()->create())->get($this->url)->assertOk();

    expect($response->streamedContent())->toBe('WEBP-BYTES')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')->toContain('private');
});

it('is forbidden to everyone else', function () {
    $owner = ShopMember::factory()->owner()->create()->user;

    foreach ([User::factory()->create(), $owner] as $user) {
        $this->actingAs($user)->get($this->url)->assertForbidden();
    }

    // Blocked accounts are logged out by the `web` middleware before reaching the controller.
    $this->actingAs(User::factory()->superAdmin()->blocked()->create())->get($this->url)->assertRedirect();

    auth()->logout();
    $this->get($this->url)->assertRedirect();
});

it('is 404 without a file or for an unknown report', function () {
    $admin = User::factory()->superAdmin()->create();
    $withoutFile = FeedbackReport::factory()->create();
    $missingFile = FeedbackReport::factory()->create(['screenshot_path' => 'feedback/gone.webp']);

    $this->actingAs($admin)->get('/admin/feedback/'.$withoutFile->ulid.'/screenshot')->assertNotFound();
    $this->actingAs($admin)->get('/admin/feedback/'.$missingFile->ulid.'/screenshot')->assertNotFound();
    $this->actingAs($admin)->get('/admin/feedback/01JZZZZZZZZZZZZZZZZZZZZZZZ/screenshot')->assertNotFound();
});
