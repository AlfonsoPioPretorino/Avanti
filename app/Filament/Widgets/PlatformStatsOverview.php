<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Admin\PlatformKpis;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * KPIs on the admin home (docs/01-PRODUCT-SPEC.md §4.9). Values come from PlatformKpis, cached for
 * 5 minutes; no polling (the 1 vCPU VPS should not recompute aggregates every few seconds).
 */
class PlatformStatsOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -1;

    protected ?string $pollingInterval = null;

    // Cached aggregates are cheap: render with the page instead of a second (lazy) request.
    protected static bool $isLazy = false;

    protected function getHeading(): string
    {
        return __('admin.kpis.heading');
    }

    protected function getDescription(): string
    {
        $computedAt = CarbonImmutable::parse(PlatformKpis::cached()['computed_at']);

        return __('admin.kpis.description', ['time' => DateFormat::time($computedAt), 'minutes' => intdiv(PlatformKpis::CACHE_SECONDS, 60)]);
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $kpis = PlatformKpis::cached();
        $shops = $kpis['shops'];
        $customers = $kpis['customers'];
        $appointments = $kpis['appointments'];
        $noShow = $kpis['no_show'];

        return [
            Stat::make(__('admin.kpis.shops_active'), self::number($shops['active']).' / '.self::number($shops['total']))
                ->description(__('admin.kpis.shops_breakdown', ['draft' => self::number($shops['draft']), 'suspended' => self::number($shops['suspended'])]))
                ->descriptionIcon(Heroicon::OutlinedBuildingStorefront)
                ->color('primary'),
            Stat::make(__('admin.kpis.shops_published'), self::number($shops['published']))
                ->description(__('admin.kpis.shops_published_help'))
                ->descriptionIcon(Heroicon::OutlinedGlobeEuropeAfrica),
            Stat::make(__('admin.kpis.customers'), self::number($customers['total']))
                ->description(__('admin.kpis.customers_breakdown', ['registered' => self::number($customers['registered']), 'guests' => self::number($customers['guests'])]))
                ->descriptionIcon(Heroicon::OutlinedUsers),
            Stat::make(__('admin.kpis.new_users_week'), self::number($kpis['new_users_week']))
                ->descriptionIcon(Heroicon::OutlinedUserPlus)
                ->description(__('admin.kpis.week_help')),
            Stat::make(__('admin.kpis.appointments_week'), self::number($appointments['week']))
                ->description(__('admin.kpis.cancelled', ['count' => self::number($appointments['week_cancelled'])]))
                ->descriptionIcon(Heroicon::OutlinedCalendarDays),
            Stat::make(__('admin.kpis.appointments_month'), self::number($appointments['month']))
                ->description(__('admin.kpis.cancelled', ['count' => self::number($appointments['month_cancelled'])]))
                ->descriptionIcon(Heroicon::OutlinedCalendar),
            Stat::make(__('admin.kpis.no_show_rate', ['days' => PlatformKpis::NO_SHOW_WINDOW_DAYS]), $noShow['rate'] === null ? '—' : self::percent($noShow['rate']))
                ->description($noShow['rate'] === null
                    ? __('admin.kpis.no_show_empty')
                    : __('admin.kpis.no_show_breakdown', ['no_show' => self::number($noShow['no_show']), 'total' => self::number($noShow['no_show'] + $noShow['completed'])]))
                ->descriptionIcon(Heroicon::OutlinedUserMinus)
                ->color($noShow['rate'] !== null && $noShow['rate'] >= 10 ? 'danger' : 'gray'),
        ];
    }

    public static function number(int $value): string
    {
        return number_format($value, 0, ',', '.');
    }

    public static function percent(float $value): string
    {
        return number_format($value, 1, ',', '.').' %';
    }
}
