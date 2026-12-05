<?php

declare(strict_types=1);

use App\Domain\Feedback\BrowserTrail;
use App\Domain\Feedback\TrailRedactor;

beforeEach(function () {
    $this->trail = new BrowserTrail(new TrailRedactor(['reimposta-password/{token}']));
});

it('keeps known events with known keys only', function () {
    $events = $this->trail->sanitise([
        ['at' => 1000, 'type' => 'view', 'path' => '/reimposta-password/abc?email=a@b.it', 'n' => 1, 'extra' => 'x'],
        ['at' => 1001, 'type' => 'click', 'tag' => 'BUTTON', 'wire' => 'confirm', 'text' => 'Conferma', 'value' => 'secret', 'n' => 3],
        ['at' => 1002, 'type' => 'click', 'tag' => 'a', 'href' => 'https://avanti.test/s/barberia?token=t', 'wire' => 'save(1)'],
        ['at' => 1003, 'type' => 'error', 'message' => str_repeat('x', 500), 'file' => 'https://avanti.test/build/app.js?v=1', 'line' => 12],
        ['at' => 1004, 'type' => 'http', 'status' => 500, 'path' => '/livewire-1/update'],
        ['at' => 1005, 'type' => 'http', 'status' => 'network', 'path' => '/cerca'],
    ], 'avanti.test');

    expect($events)->toBe([
        ['at' => 1000, 'type' => 'view', 'path' => '/reimposta-password/…?email=…', 'n' => 1],
        ['at' => 1001, 'type' => 'click', 'tag' => 'button', 'wire' => 'confirm', 'n' => 3],
        ['at' => 1002, 'type' => 'click', 'tag' => 'a', 'href' => '/s/barberia?token=…', 'n' => 1],
        ['at' => 1003, 'type' => 'error', 'message' => str_repeat('x', 200), 'file' => '/build/app.js', 'line' => 12, 'n' => 1],
        ['at' => 1004, 'type' => 'http', 'status' => 500, 'path' => '/livewire-1/update', 'n' => 1],
        ['at' => 1005, 'type' => 'http', 'status' => 'network', 'path' => '/cerca', 'n' => 1],
    ]);
});

it('drops unknown types, bad values and foreign paths', function () {
    expect($this->trail->sanitise([
        ['at' => 1, 'type' => 'input', 'value' => 'password123'],
        ['type' => 'view', 'path' => '/cerca'],
        ['at' => 'yesterday', 'type' => 'view', 'path' => '/cerca'],
        ['at' => 1, 'type' => 'view', 'path' => 'https://evil.example/x'],
        ['at' => 1, 'type' => 'click', 'tag' => '<script>'],
        ['at' => 1, 'type' => 'error', 'message' => ''],
        ['at' => 1, 'type' => 'http', 'status' => 42, 'path' => '/x'],
        ['at' => 1, 'type' => 'view', 'path' => '/ok', 'n' => 0],
        'garbage',
    ], 'avanti.test'))->toBe([
        ['at' => 1, 'type' => 'view', 'path' => '/ok', 'n' => 1],
    ])->and($this->trail->sanitise('not a list', 'avanti.test'))->toBe([]);
});

it('keeps the last 30 events', function () {
    $payload = array_map(fn (int $i): array => ['at' => $i, 'type' => 'view', 'path' => '/p'.$i], range(1, 40));

    $events = $this->trail->sanitise($payload, 'avanti.test');

    expect($events)->toHaveCount(BrowserTrail::MAX_EVENTS)
        ->and($events[0]['path'])->toBe('/p11')
        ->and($events[29]['path'])->toBe('/p40');
});
