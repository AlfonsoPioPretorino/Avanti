<?php

declare(strict_types=1);

namespace App\Domain\Ratings;

use App\Enums\RatingStatus;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/**
 * What a card or the shop page shows about the ratings (docs/09-RATINGS.md §4): from 3 published
 * ratings the average ("4,6") and the count, otherwise "Nuovo su Avanti". Reads the aggregate columns;
 * the distribution (5→1) costs one query and is loaded only where shown (withDistribution()).
 */
final readonly class RatingSummary
{
    /**
     * @param  array<int, int>  $distribution  stars => count, 5 → 1 (empty until loaded)
     */
    public function __construct(
        public int $count,
        public ?float $average,
        public array $distribution = [],
    ) {}

    public static function for(Shop $shop): self
    {
        $average = $shop->getAttribute('rating_avg');

        return new self((int) $shop->getAttribute('rating_count'), $average === null ? null : (float) $average);
    }

    public static function withDistribution(Shop $shop): self
    {
        if ((int) $shop->getAttribute('rating_count') === 0) {
            return new self(0, null, [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]);
        }

        $counts = DB::table('shop_ratings')
            ->where('shop_id', $shop->id)
            ->where('status', RatingStatus::Published->value)
            ->groupBy('stars')
            ->pluck(DB::raw('COUNT(*)'), 'stars');

        $distribution = [];
        foreach ([5, 4, 3, 2, 1] as $stars) {
            $distribution[$stars] = (int) ($counts[$stars] ?? 0);
        }

        return new self((int) $shop->getAttribute('rating_count'), self::for($shop)->average, $distribution);
    }

    /** Average shown only from RatingRules::MIN_FOR_AVERAGE ratings. */
    public function showsAverage(): bool
    {
        return $this->count >= RatingRules::MIN_FOR_AVERAGE && $this->average !== null;
    }

    /** "4,6" */
    public function averageLabel(): string
    {
        return number_format((float) $this->average, 1, ',', '');
    }

    /** Average rounded to the nearest half star, for drawing stars. */
    public function roundedStars(): float
    {
        return round((float) $this->average * 2) / 2;
    }

    /** "128 valutazioni" */
    public function countLabel(): string
    {
        return trans_choice('ratings.summary.count', $this->count, ['count' => number_format($this->count, 0, ',', '.')]);
    }

    /** Screen-reader sentence: "Valutazione 4,6 su 5, 128 valutazioni" / "Nuovo su Avanti". */
    public function accessibleLabel(): string
    {
        return $this->showsAverage()
            ? __('ratings.summary.accessible', ['average' => $this->averageLabel(), 'count' => $this->countLabel()])
            : __('ratings.summary.new');
    }

    /**
     * For JSON (map card).
     *
     * @return array{average: string|null, count: string|null, stars: float|null, label: string}
     */
    public function toArray(): array
    {
        return $this->showsAverage()
            ? ['average' => $this->averageLabel(), 'count' => $this->countLabel(), 'stars' => $this->roundedStars(), 'label' => $this->accessibleLabel()]
            : ['average' => null, 'count' => null, 'stars' => null, 'label' => __('ratings.summary.new')];
    }
}
