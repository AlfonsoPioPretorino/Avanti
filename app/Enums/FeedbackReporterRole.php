<?php

declare(strict_types=1);

namespace App\Enums;

/** Who sent a pilot feedback report, from the page context (docs/10-PILOT-FEEDBACK.md §5). */
enum FeedbackReporterRole: string
{
    case Guest = 'guest';
    case User = 'user';
    case Owner = 'owner';
    case Staff = 'staff';
    case Admin = 'admin';

    public function label(): string
    {
        return __('enums.feedback_reporter_role.'.$this->value);
    }
}
