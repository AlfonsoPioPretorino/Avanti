<?php

declare(strict_types=1);

namespace App\Actions\Feedback;

use App\Domain\Audit\AuditLogger;
use App\Models\FeedbackReport;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Super Admin deletes a pilot feedback report (docs/10-PILOT-FEEDBACK.md §7): the row now, the screenshot
 * file once the (outermost) transaction commits. Audited as `feedback.deleted` without personal data.
 */
final class DeleteFeedbackReport
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @throws AuthorizationException
     */
    public function handle(User $admin, FeedbackReport $report): void
    {
        Gate::forUser($admin)->authorize('delete', $report);

        DB::transaction(function () use ($report): void {
            $locked = FeedbackReport::query()->whereKey($report->getKey())->lockForUpdate()->first();

            if ($locked === null) {
                return;
            }

            $this->audit->log('feedback.deleted', $locked, [
                'type' => $locked->type->value,
                'status' => $locked->status->value,
                'had_screenshot' => filled($locked->screenshot_path),
            ]);

            $locked->delete();

            // A rollback keeps the file.
            DB::afterCommit(fn () => $locked->deleteScreenshot());
        });
    }
}
