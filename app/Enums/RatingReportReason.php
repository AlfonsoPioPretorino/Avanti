<?php

declare(strict_types=1);

namespace App\Enums;

/** Why a rating was reported ("Segnala", docs/09-RATINGS.md §6). */
enum RatingReportReason: string
{
    case Offensive = 'offensive';
    /** Not about this shop, or not genuine. */
    case Fake = 'fake';
    case PersonalData = 'personal_data';
    case Spam = 'spam';
    case Other = 'other';

    public function label(): string
    {
        return __('enums.rating_report_reason.'.$this->value);
    }

    /**
     * @return array<string, string> value => label, for selects
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
