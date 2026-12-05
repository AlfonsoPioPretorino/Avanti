<?php

declare(strict_types=1);

use App\Domain\Feedback\ServerTrail;
use App\Http\Middleware\AssignRequestId;
use App\Livewire\Feedback\ReportWidget;
use App\Models\Shop;
use App\Models\ShopMember;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/**
 * A real Livewire update request for the component rendered on the given page (so the `web` middleware runs).
 */
function feedbackLivewireRequest(object $test, string $pageUrl, string $componentName, string $method): TestResponse
{
    $html = (string) $test->get($pageUrl)->assertOk()->getContent();

    preg_match_all('/wire:snapshot="([^"]+)"/', $html, $matches);

    $snapshot = collect($matches[1])
        ->map(fn (string $raw): string => html_entity_decode($raw, ENT_QUOTES))
        ->first(fn (string $json): bool => (json_decode($json, true)['memo']['name'] ?? null) === $componentName);

    expect($snapshot)->not->toBeNull();

    return $test->withHeaders(['X-Livewire' => 'true'])->postJson(app('livewire')->getUpdateUri(), [
        '_token' => csrf_token(),
        'components' => [[
            'snapshot' => $snapshot,
            'updates' => [],
            'calls' => [['path' => '', 'method' => $method, 'params' => []]],
        ]],
    ]);
}

function feedbackSessionTrail(): array
{
    return app(ServerTrail::class)->get(session()->driver());
}

beforeEach(fn () => config(['avanti.feedback.enabled' => true]));

it('records each request in the session trail', function () {
    $response = $this->get(route('search', ['q' => 'barbiere']))->assertOk();
    $this->get(route('shops.show', 'non-esiste'))->assertNotFound();

    $trail = feedbackSessionTrail();

    expect($trail)->toHaveCount(2)
        ->and($trail[0])->toMatchArray([
            'method' => 'GET',
            'path' => '/cerca?q=barbiere',
            'route' => 'search',
            'status' => 200,
            'rid' => $response->headers->get('X-Request-Id'),
            'calls' => [],
            'n' => 1,
        ])
        ->and($trail[1])->toMatchArray(['path' => '/s/non-esiste', 'route' => 'shops.show', 'status' => 404]);
});

it('collapses repeated identical requests', function () {
    $this->get(route('search'));
    $this->get(route('search'));
    $last = $this->get(route('search'));

    $trail = feedbackSessionTrail();

    expect($trail)->toHaveCount(1)
        ->and($trail[0]['n'])->toBe(3)
        ->and($trail[0]['rid'])->toBe($last->headers->get('X-Request-Id'));
});

it('keeps the last 30 requests', function () {
    foreach (range(1, 33) as $i) {
        $this->get(route('search', ['q' => 'q'.$i]));
    }

    $trail = feedbackSessionTrail();

    expect($trail)->toHaveCount(30)
        ->and($trail[0]['path'])->toBe('/cerca?q=q4');
});

it('redacts query and route parameters', function () {
    $this->get('/reimposta-password/segretissimo?email=mario%40example.com');
    $this->get(route('search', ['q' => 'x', 'token' => 'abc']));

    expect(collect(feedbackSessionTrail())->pluck('path')->all())
        ->toBe(['/reimposta-password/…?email=…', '/cerca?q=x&token=…']);
});

it('records Livewire calls as component.method on the page path', function () {
    $owner = ShopMember::factory()->owner()->for($shop = Shop::factory()->active()->create())->create()->user;
    $this->actingAs($owner);

    feedbackLivewireRequest($this, route('shop.dashboard', $shop), 'shop.unavailable-appointments-banner', 'refresh')->assertOk();

    $last = collect(feedbackSessionTrail())->last();

    expect($last)->toMatchArray([
        'method' => 'LW',
        'path' => '/gestione/'.$shop->slug,
        'route' => null,
        'status' => 200,
        'calls' => ['shop.unavailable-appointments-banner.refresh'],
    ]);
});

it('collects Livewire calls through the call listener', function () {
    Livewire::test(ReportWidget::class)->call('removeScreenshot');

    // The widget's own calls are never collected.
    expect(app(ServerTrail::class)->calls())->toBe([]);
});

it('skips the widget requests, admin, uploads and the health check', function () {
    feedbackLivewireRequest($this, route('search'), 'feedback.report-widget', 'preview')->assertOk();
    $this->get('/admin/login');
    $this->get('/up');

    expect(collect(feedbackSessionTrail())->pluck('path')->all())->toBe(['/cerca']);
});

it('records nothing while the feature is off', function () {
    config(['avanti.feedback.enabled' => false]);

    $this->get(route('search'))->assertOk();

    expect(session()->has(ServerTrail::SESSION_KEY))->toBeFalse();
});

it('gives every request an ID in the header and the log context, also with the feature off', function () {
    config(['avanti.feedback.enabled' => false]);

    $response = $this->get(route('search'));
    $id = $response->headers->get(AssignRequestId::HEADER);

    expect($id)->toMatch('/^[a-z0-9]{16}$/')
        ->and(Log::sharedContext()['request_id'] ?? null)->toBe($id);

    expect($this->get(route('search'))->headers->get(AssignRequestId::HEADER))->not->toBe($id);
});
