<?php

declare(strict_types=1);

namespace App\Enums;

/** What a pilot feedback report is about (docs/10-PILOT-FEEDBACK.md §4). */
enum FeedbackType: string
{
    case Bug = 'bug';
    case Confusing = 'confusing';
    case Idea = 'idea';

    public function label(): string
    {
        return __('enums.feedback_type.'.$this->value);
    }
}
