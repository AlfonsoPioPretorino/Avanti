<?php

declare(strict_types=1);

use App\Domain\Tenancy\CurrentShop;
use App\Enums\FeedbackReporterRole;
use App\Enums\FeedbackType;
use App\Livewire\Feedback\ReportWidget;
use App\Models\FeedbackReport;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function () {
    config(['avanti.feedback.enabled' => true, 'avanti.version' => 'test-1']);
});

function feedbackWidget(): Testable
{
    return Livewire::test(ReportWidget::class);
}

it('requires a name from guests but not an email', function () {
    feedbackWidget()
        ->set('description', 'Il pulsante Conferma non risponde.')
        ->call('send')
        ->assertHasErrors(['name' => 'required']);

    expect(FeedbackReport::query()->count())->toBe(0);

    feedbackWidget()
        ->set('type', 'confusing')
        ->set('description', 'Il pulsante Conferma non risponde.')
        ->set('name', 'Mario')
        ->call('send', [], ['url' => url('/cerca?q=barbiere&email=a@b.it'), 'viewport' => '390x844', 'language' => 'it-IT'])
        ->assertHasNoErrors()
        ->assertDispatched('toast', type: 'success', message: __('feedback.sent'))
        ->assertDispatched('close-modal', name: ReportWidget::MODAL)
        ->assertSet('description', '')
        ->assertSet('name', '');

    $report = FeedbackReport::query()->sole();

    expect($report)
        ->type->toBe(FeedbackType::Confusing)
        ->description->toBe('Il pulsante Conferma non risponde.')
        ->reporter_name->toBe('Mario')
        ->reporter_email->toBeNull()
        ->user_id->toBeNull()
        ->reporter_role->toBe(FeedbackReporterRole::Guest)
        ->shop_id->toBeNull()
        ->page_url->toBe('/cerca?q=barbiere&email=…')
        ->viewport->toBe('390x844')
        ->language->toBe('it-IT')
        ->app_version->toBe('test-1')
        ->include_trail->toBeTrue();
});

it('validates the fields', function () {
    feedbackWidget()
        ->set('type', 'other')
        ->set('description', 'corta')
        ->set('name', str_repeat('a', 101))
        ->set('email', 'non-una-email')
        ->call('send')
        ->assertHasErrors(['type', 'description' => 'min', 'name' => 'max', 'email' => 'email']);

    feedbackWidget()
        ->set('description', str_repeat('a', 2001))
        ->set('name', 'Mario')
        ->call('send')
        ->assertHasErrors(['description' => 'max']);
});

it('ignores bad context values from the browser', function () {
    feedbackWidget()
        ->set('description', 'Qualcosa non va nella pagina.')
        ->set('name', 'Mario')
        ->call('send', [], ['url' => 'https://evil.example/phish', 'viewport' => '<b>', 'language' => str_repeat('x', 50)])
        ->assertHasNoErrors();

    expect(FeedbackReport::query()->sole())
        ->page_url->toBeNull()
        ->viewport->toBeNull()
        ->language->toBeNull();
});

it('takes name and email from the account of a logged-in user', function () {
    $user = User::factory()->create(['first_name' => 'Giulia', 'last_name' => 'Bianchi', 'email' => 'giulia@example.com']);

    Livewire::actingAs($user)->test(ReportWidget::class)
        ->assertSee('giulia@example.com')
        ->set('description', 'Non trovo le mie prenotazioni.')
        ->set('name', 'Falso')
        ->set('email', 'falso@example.com')
        ->call('send')
        ->assertHasNoErrors();

    expect(FeedbackReport::query()->sole())
        ->reporter_name->toBe('Giulia Bianchi')
        ->reporter_email->toBe('giulia@example.com')
        ->user_id->toBe($user->id)
        ->reporter_role->toBe(FeedbackReporterRole::User);
});

it('detects the role and the shop of the page', function (Closure $setup, FeedbackReporterRole $role, bool $withShop) {
    $shop = Shop::factory()->active()->create();
    $user = $setup($shop);

    app(CurrentShop::class)->set($shop);

    Livewire::actingAs($user)->test(ReportWidget::class)
        ->set('description', 'Il calendario non si aggiorna.')
        ->call('send')
        ->assertHasNoErrors();

    expect(FeedbackReport::query()->sole())
        ->reporter_role->toBe($role)
        ->shop_id->toBe($withShop ? $shop->id : null);
})->with([
    'owner' => [fn (Shop $shop) => ShopMember::factory()->owner()->for($shop)->create()->user, FeedbackReporterRole::Owner, true],
    'staff' => [fn (Shop $shop) => ShopMember::factory()->staff()->for($shop)->create()->user, FeedbackReporterRole::Staff, true],
    'inactive member' => [fn (Shop $shop) => ShopMember::factory()->staff()->inactive()->for($shop)->create()->user, FeedbackReporterRole::User, false],
    'other shop member' => [fn (Shop $shop) => ShopMember::factory()->owner()->create()->user, FeedbackReporterRole::User, false],
    'super admin' => [fn (Shop $shop) => User::factory()->superAdmin()->create(), FeedbackReporterRole::Admin, false],
]);

it('stores both trails, or none when the switch is off', function () {
    $this->get(route('search', ['q' => 'barbiere']));
    $browser = [
        ['at' => 1_733_000_000_000, 'type' => 'click', 'tag' => 'button', 'wire' => 'confirm', 'text' => 'Conferma', 'n' => 1],
        ['at' => 1_733_000_001_000, 'type' => 'unknown', 'n' => 1],
    ];

    feedbackWidget()
        ->set('description', 'Ho premuto Conferma e niente.')
        ->set('name', 'Mario')
        ->call('send', $browser)
        ->assertHasNoErrors();

    $report = FeedbackReport::query()->sole();

    expect($report->server_trail)->toHaveCount(1)
        ->and($report->server_trail[0])->toMatchArray(['method' => 'GET', 'path' => '/cerca?q=barbiere', 'route' => 'search'])
        ->and($report->browser_trail)->toEqual([
            ['at' => 1_733_000_000_000, 'type' => 'click', 'tag' => 'button', 'wire' => 'confirm', 'n' => 1],
        ]);

    $report->delete();

    feedbackWidget()
        ->set('description', 'Ho premuto Conferma e niente.')
        ->set('name', 'Mario')
        ->set('includeTrail', false)
        ->call('send', $browser)
        ->assertHasNoErrors();

    expect(FeedbackReport::query()->sole())
        ->include_trail->toBeFalse()
        ->server_trail->toBeNull()
        ->browser_trail->toBeNull();
});

it('shows the server trail in the preview', function () {
    $this->get(route('search', ['q' => 'barbiere']));

    $trail = feedbackWidget()->call('preview')->effects['returns'][0] ?? null;

    expect($trail)->toHaveCount(1)
        ->and($trail[0]['path'])->toBe('/cerca?q=barbiere');
});

it('stores the screenshot privately as WebP, at most 1600 px', function () {
    Storage::fake('local');
    Storage::fake('public');

    feedbackWidget()
        ->set('description', 'Guarda lo screenshot allegato.')
        ->set('name', 'Mario')
        ->set('screenshot', UploadedFile::fake()->image('schermata.png', 2400, 1200))
        ->assertHasNoErrors()
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('screenshot', null);

    $path = FeedbackReport::query()->sole()->screenshot_path;

    expect($path)->toStartWith('feedback/')->toEndWith('.webp');
    Storage::disk('local')->assertExists($path);
    Storage::disk('public')->assertMissing($path);

    [$width, $height] = getimagesize(Storage::disk('local')->path($path));
    expect([$width, $height])->toBe([1600, 800]);
});

it('refuses screenshots that are not images', function () {
    Storage::fake('local');

    feedbackWidget()
        ->set('screenshot', UploadedFile::fake()->create('note.pdf', 10, 'application/pdf'))
        ->assertHasErrors('screenshot');
});

it('limits reports per IP', function () {
    config(['avanti.feedback.per_hour' => 2]);

    foreach (range(1, 3) as $i) {
        $widget = feedbackWidget()
            ->set('description', 'Segnalazione numero '.$i.'.')
            ->set('name', 'Mario')
            ->call('send');
    }

    $widget->assertHasErrors('report');
    expect(FeedbackReport::query()->count())->toBe(2);
});

it('refuses to send while the feature is off', function () {
    config(['avanti.feedback.enabled' => false]);

    feedbackWidget()
        ->set('description', 'Il pulsante Conferma non risponde.')
        ->set('name', 'Mario')
        ->call('send')
        ->assertStatus(404);

    expect(FeedbackReport::query()->count())->toBe(0);
});
