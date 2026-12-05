<?php

declare(strict_types=1);

use App\Domain\Feedback\ServerTrail;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;

function feedbackTrailEvent(array $overrides = []): array
{
    return [
        'at' => 100,
        'method' => 'GET',
        'path' => '/cerca',
        'route' => 'search',
        'status' => 200,
        'rid' => 'aaaaaaaaaaaaaaaa',
        'calls' => [],
        ...$overrides,
    ];
}

beforeEach(function () {
    $this->session = new Store('test', new ArraySessionHandler(10));
    $this->trail = new ServerTrail;
});

it('keeps only the last 30 events', function () {
    foreach (range(1, 35) as $i) {
        $this->trail->push($this->session, feedbackTrailEvent(['at' => $i, 'path' => '/p'.$i]));
    }

    $events = $this->trail->get($this->session);

    expect($events)->toHaveCount(30)
        ->and($events[0]['path'])->toBe('/p6')
        ->and($events[29]['path'])->toBe('/p35');
});

it('collapses consecutive identical events with a counter', function () {
    $poll = feedbackTrailEvent(['method' => 'LW', 'path' => '/gestione/x/calendario', 'route' => null, 'calls' => ['shop.calendar.calendar-page.version']]);

    $this->trail->push($this->session, feedbackTrailEvent());
    $this->trail->push($this->session, [...$poll, 'at' => 200, 'rid' => 'r1']);
    $this->trail->push($this->session, [...$poll, 'at' => 220, 'rid' => 'r2']);
    $this->trail->push($this->session, [...$poll, 'at' => 240, 'rid' => 'r3']);
    $this->trail->push($this->session, [...$poll, 'at' => 260, 'status' => 500, 'rid' => 'r4']);

    $events = $this->trail->get($this->session);

    expect($events)->toHaveCount(3)
        ->and($events[1])->toMatchArray(['n' => 3, 'at' => 240, 'rid' => 'r3'])
        ->and($events[2])->toMatchArray(['n' => 1, 'status' => 500]);
});

it('collects Livewire calls but never the widget ones', function () {
    $this->trail->recordCall('booking.wizard', 'confirm');
    $this->trail->recordCall(ServerTrail::WIDGET_COMPONENT, 'send');

    expect($this->trail->calls())->toBe(['booking.wizard.confirm']);

    $this->trail->resetCalls();
    expect($this->trail->calls())->toBe([]);
});
