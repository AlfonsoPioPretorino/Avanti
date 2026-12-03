<?php

declare(strict_types=1);

use App\Support\ItalianHolidays;

it('computes Gregorian Easter Sunday', function (int $year, string $easter) {
    expect(ItalianHolidays::easter($year)->toDateString())->toBe($easter);
})->with([
    [2000, '2000-04-23'],
    [2008, '2008-03-23'],
    [2011, '2011-04-24'],
    [2019, '2019-04-21'],
    [2024, '2024-03-31'],
    [2025, '2025-04-20'],
    [2026, '2026-04-05'],
    [2027, '2027-03-28'],
    [2028, '2028-04-16'],
    [2038, '2038-04-25'],
    [2285, '2285-03-22'], // earliest possible date
    [2049, '2049-04-18'],
]);

it('lists all Italian national holidays of a year in date order', function () {
    $list = array_map(
        fn (array $h): array => [$h['date']->toDateString(), $h['key'], $h['name']],
        ItalianHolidays::forYear(2027),
    );

    expect($list)->toBe([
        ['2027-01-01', 'capodanno', 'Capodanno'],
        ['2027-01-06', 'epifania', 'Epifania'],
        ['2027-03-28', 'pasqua', 'Pasqua'],
        ['2027-03-29', 'pasquetta', 'Lunedì dell\'Angelo (Pasquetta)'],
        ['2027-04-25', 'liberazione', 'Festa della Liberazione'],
        ['2027-05-01', 'lavoro', 'Festa dei Lavoratori'],
        ['2027-06-02', 'repubblica', 'Festa della Repubblica'],
        ['2027-08-15', 'ferragosto', 'Ferragosto'],
        ['2027-11-01', 'ognissanti', 'Ognissanti'],
        ['2027-12-08', 'immacolata', 'Immacolata Concezione'],
        ['2027-12-25', 'natale', 'Natale'],
        ['2027-12-26', 'santo_stefano', 'Santo Stefano'],
    ]);
});

it('keeps both entries when Easter falls on Liberation Day', function () {
    $onApril25 = array_values(array_filter(
        ItalianHolidays::forYear(2038),
        fn (array $h): bool => $h['date']->toDateString() === '2038-04-25',
    ));

    expect(array_column($onApril25, 'key'))->toBe(['liberazione', 'pasqua'])
        ->and(ItalianHolidays::forYear(2038))->toHaveCount(12);
});

it('puts Pasquetta on the Monday after Easter, even across months', function () {
    $pasquetta = collect(ItalianHolidays::forYear(2024))->firstWhere('key', 'pasquetta');

    expect($pasquetta['date']->toDateString())->toBe('2024-04-01')
        ->and($pasquetta['date']->isMonday())->toBeTrue();
});
