<?php

declare(strict_types=1);

namespace App\Enums;

/** Triage state of a pilot feedback report, set by Super Admins (docs/10-PILOT-FEEDBACK.md §7). */
enum FeedbackStatus: string
{
    case New = 'new';
    case Seen = 'seen';
    case Fixed = 'fixed';
    case NotABug = 'not_a_bug';

    public function label(): string
    {
        return __('enums.feedback_status.'.$this->value);
    }
}
