<?php

declare(strict_types=1);

use App\Filament\Resources\FeedbackReports\Support\TrailTimeline;
use Carbon\CarbonImmutable;

it('merges server (seconds) and browser (milliseconds) events by time, in Rome time', function () {
    $base = CarbonImmutable::parse('2027-01-12 09:30:00', 'UTC'); // 10:30 in Rome (CET)

    $server = [
        ['at' => $base->getTimestamp(), 'method' => 'GET', 'path' => '/cerca', 'route' => 'search', 'status' => 200, 'rid' => 'abcd1234efgh5678', 'calls' => [], 'n' => 1],
        ['at' => $base->addSeconds(10)->getTimestamp(), 'method' => 'POST', 'path' => '/cerca', 'route' => 'search', 'status' => 500, 'rid' => 'zzzz1234efgh5678', 'calls' => ['public.search.searchArea'], 'n' => 3],
    ];
    $browser = [
        ['at' => $base->addSeconds(5)->getTimestampMs(), 'type' => 'click', 'tag' => 'button', 'wire' => 'searchArea', 'n' => 1],
        ['at' => $base->addSeconds(11)->getTimestampMs(), 'type' => 'http', 'status' => 500, 'path' => '/livewire/update', 'n' => 1],
        ['at' => $base->subSeconds(2)->getTimestampMs(), 'type' => 'view', 'path' => '/cerca', 'n' => 1],
    ];

    $rows = TrailTimeline::build($server, $browser);

    expect(array_column($rows, 'time'))->toBe(['10:29:58', '10:30:00', '10:30:05', '10:30:10', '10:30:11'])
        ->and(array_column($rows, 'source'))->toBe(['browser', 'server', 'browser', 'server', 'browser'])
        ->and(array_column($rows, 'description'))->toBe([
            'pagina /cerca',
            'GET /cerca → 200 · search',
            'clic button · wire:searchArea',
            'POST /cerca → 500 · search · public.search.searchArea',
            'richiesta fallita 500 /livewire/update',
        ])
        ->and($rows[1]['source_label'])->toBe('Server')
        ->and($rows[0]['source_label'])->toBe('Browser')
        ->and(array_column($rows, 'request_id'))->toBe([null, 'abcd1234efgh5678', null, 'zzzz1234efgh5678', null])
        ->and(array_column($rows, 'count'))->toBe([1, 1, 1, 3, 1])
        ->and(array_column($rows, 'is_problem'))->toBe([false, false, false, true, true]);
});

it('describes links, JS errors and network failures', function () {
    expect(TrailTimeline::describeBrowser(['type' => 'click', 'tag' => 'a', 'href' => '/prenota/abc']))->toBe('clic a · → /prenota/abc')
        ->and(TrailTimeline::describeBrowser(['type' => 'error', 'message' => 'x is undefined', 'file' => 'app.js', 'line' => 12]))
        ->toBe('errore JS: x is undefined (app.js:12)')
        ->and(TrailTimeline::describeBrowser(['type' => 'error', 'message' => 'boom']))->toBe('errore JS: boom')
        ->and(TrailTimeline::describeBrowser(['type' => 'http', 'status' => 'network', 'path' => '/livewire/update']))
        ->toBe('richiesta fallita rete /livewire/update')
        ->and(TrailTimeline::describeBrowser(['type' => 'mystery']))->toBe('evento sconosciuto');
});

it('uses summer time and tolerates missing or malformed trails', function () {
    $summer = CarbonImmutable::parse('2027-07-01 08:00:00', 'UTC');

    $rows = TrailTimeline::build(
        [['at' => $summer->getTimestamp(), 'method' => 'GET', 'path' => '/', 'route' => null, 'status' => 200, 'rid' => 'r', 'calls' => [], 'n' => 1], 'junk', ['at' => 'yesterday']],
        null,
    );

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['time'])->toBe('10:00:00')
        ->and($rows[0]['description'])->toBe('GET / → 200')
        ->and(TrailTimeline::build(null, null))->toBe([]);
});
