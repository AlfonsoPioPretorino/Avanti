<?php

declare(strict_types=1);

namespace App\Domain\Ratings;

use App\Enums\RatingStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Più votati" ranking (docs/09-RATINGS.md §4): weighted (Bayesian) average
 * `score = (C × m + sum of stars) / (C + count)`, C = RatingRules::SCORE_WEIGHT and m = platform mean of the
 * published ratings (cached for an hour). So 5,0 from 3 ratings does not beat 4,8 from 200.
 */
final class RatingScore
{
    public const string CACHE_KEY = 'ratings.platform_mean';

    private function __construct() {}

    public static function weighted(float $sum, int $count, float $mean, int $weight = RatingRules::SCORE_WEIGHT): float
    {
        return ($weight * $mean + $sum) / ($weight + $count);
    }

    /** Mean of every published rating on the platform, cached 1 h; RatingRules::DEFAULT_MEAN when there are none. */
    public static function platformMean(): float
    {
        return Cache::remember(self::CACHE_KEY, 3600, function (): float {
            $average = DB::table('shop_ratings')->where('status', RatingStatus::Published->value)->avg('stars');

            return $average === null ? RatingRules::DEFAULT_MEAN : round((float) $average, 4);
        });
    }

    /**
     * The score in SQL from the shop aggregate columns; bindings: weight, mean, weight.
     * (`rating_avg × rating_count` is the sum up to the 2-decimal rounding of the average: plenty for a ranking.)
     */
    public static function sql(string $countColumn = 'shops.rating_count', string $averageColumn = 'shops.rating_avg'): string
    {
        return "((? * ? + COALESCE({$averageColumn}, 0) * {$countColumn}) / (? + {$countColumn}))";
    }
}
