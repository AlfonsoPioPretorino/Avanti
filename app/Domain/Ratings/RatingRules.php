<?php

declare(strict_types=1);

namespace App\Domain\Ratings;

/** The numbers of docs/09-RATINGS.md in one place. */
final class RatingRules
{
    /** Ratings needed before an average is shown (and before a shop ranks in "Più votati"). */
    public const int MIN_FOR_AVERAGE = 3;

    /** A visit can be rated until the end of the 60th local day after it. */
    public const int WINDOW_DAYS = 60;

    public const int BODY_MAX = 1000;

    public const int REPLY_MAX = 1000;

    public const int REPORT_NOTE_MAX = 255;

    public const int HIDE_REASON_MAX = 255;

    public const int SUBMISSIONS_PER_HOUR = 10;

    public const int REPORTS_PER_DAY = 10;

    /** Weight of the platform mean in the "Più votati" score (as if every shop had C extra average ratings). */
    public const int SCORE_WEIGHT = 5;

    /** Platform mean used before any rating exists. */
    public const float DEFAULT_MEAN = 4.0;

    /** No second invitation for the same user and shop within this many days (nor after a recent rating). */
    public const int INVITATION_THROTTLE_DAYS = 60;

    /** Ratings per page on the public shop page / the owner's page. */
    public const int PUBLIC_PER_PAGE = 10;

    public const int OWNER_PER_PAGE = 20;

    private function __construct() {}
}
