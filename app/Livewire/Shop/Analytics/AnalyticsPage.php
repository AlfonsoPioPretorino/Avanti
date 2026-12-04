<?php

declare(strict_types=1);

namespace App\Livewire\Shop\Analytics;

use App\Domain\Analytics\AnalyticsPeriod;
use App\Domain\Analytics\ShopAnalytics;
use App\Models\Shop;
use App\Models\ShopMember;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * /gestione/{shop}/statistiche: customer analytics for the owner (ShopPolicy::viewAnalytics). Thin: the
 * filters live in the URL, every number comes from ShopAnalytics (cached). An invalid custom period shows
 * an error and the default period (last 30 days); an unknown member or threshold falls back silently.
 */
#[Layout('components.layouts.shop')]
class AnalyticsPage extends Component
{
    #[Locked]
    public Shop $shop;

    /** AnalyticsPeriod::PRESETS or AnalyticsPeriod::CUSTOM. */
    #[Url(as: 'periodo', except: AnalyticsPeriod::DEFAULT)]
    public string $period = AnalyticsPeriod::DEFAULT;

    /** Custom period, local dates "Y-m-d". */
    #[Url(as: 'dal', except: '')]
    public string $from = '';

    #[Url(as: 'al', except: '')]
    public string $to = '';

    /** Member id, '' = whole shop. */
    #[Url(as: 'collaboratore', except: '')]
    public string $member = '';

    /** "Not seen for N days" threshold (ShopAnalytics::LAPSED_THRESHOLDS). */
    #[Url(as: 'assenza', except: '60')]
    public string $lapsedDays = '60';

    public function mount(Shop $shop): void
    {
        $this->authorize('viewAnalytics', $shop);

        $this->shop = $shop;

        if ($this->period === AnalyticsPeriod::CUSTOM && ($this->from === '' || $this->to === '')) {
            // Opening "Personalizzato" starts from the last 30 days, ready to be changed.
            $default = AnalyticsPeriod::preset(AnalyticsPeriod::DEFAULT, $shop->timezone);
            $this->from = $this->from !== '' ? $this->from : $default->from;
            $this->to = $this->to !== '' ? $this->to : $default->to;
        }
    }

    public function updatedPeriod(): void
    {
        if ($this->period === AnalyticsPeriod::CUSTOM) {
            $current = $this->resolvePeriod();
            $this->from = $current->from;
            $this->to = $current->to;
        } else {
            $this->from = '';
            $this->to = '';
        }
    }

    private function resolvePeriod(): AnalyticsPeriod
    {
        $timezone = $this->shop->timezone;

        if ($this->period === AnalyticsPeriod::CUSTOM) {
            try {
                return AnalyticsPeriod::custom($this->from, $this->to, $timezone);
            } catch (InvalidArgumentException $error) {
                $this->addError('customPeriod', __('analytics.period.errors.'.$error->getMessage(), ['days' => AnalyticsPeriod::MAX_DAYS]));
            }
        }

        $preset = in_array($this->period, AnalyticsPeriod::PRESETS, true) ? $this->period : AnalyticsPeriod::DEFAULT;

        return AnalyticsPeriod::preset($preset, $timezone);
    }

    /**
     * Every member of the shop, inactive ones too (their past visits still count).
     *
     * @return Collection<int, ShopMember>
     */
    private function members(): Collection
    {
        return $this->shop->members()
            ->orderByDesc('is_active')
            ->orderBy('sort_order')
            ->orderBy('display_name')
            ->get(['id', 'shop_id', 'display_name', 'is_active']);
    }

    public function render(): View
    {
        $this->authorize('viewAnalytics', $this->shop);
        $this->resetErrorBag();

        $period = $this->resolvePeriod();
        $members = $this->members();
        $memberId = ctype_digit($this->member) && $members->contains('id', (int) $this->member) ? (int) $this->member : null;
        $lapsedDays = in_array((int) $this->lapsedDays, ShopAnalytics::LAPSED_THRESHOLDS, true) ? (int) $this->lapsedDays : ShopAnalytics::DEFAULT_LAPSED_DAYS;

        $report = (new ShopAnalytics($this->shop, $period, $memberId, $lapsedDays))->report();

        return view('livewire.shop.analytics.index', [
            'report' => $report,
            'resolvedPeriod' => $period,
            'members' => $members,
            'memberName' => $memberId !== null ? $members->firstWhere('id', $memberId)?->display_name : null,
            'periods' => [
                AnalyticsPeriod::PRESET_30 => __('analytics.period.last_30'),
                AnalyticsPeriod::PRESET_90 => __('analytics.period.last_90'),
                AnalyticsPeriod::PRESET_365 => __('analytics.period.last_365'),
                AnalyticsPeriod::CUSTOM => __('analytics.period.custom'),
            ],
            'thresholds' => collect(ShopAnalytics::LAPSED_THRESHOLDS)
                ->mapWithKeys(fn (int $days): array => [$days => __('analytics.lapsed.threshold_option', ['days' => $days])])
                ->all(),
            'today' => CarbonImmutable::now($this->shop->timezone)->format('Y-m-d'),
        ])->layoutData([
            'title' => __('analytics.title'),
            'shopName' => $this->shop->name,
        ]);
    }
}
