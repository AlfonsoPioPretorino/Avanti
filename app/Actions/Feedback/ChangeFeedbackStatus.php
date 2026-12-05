<?php

declare(strict_types=1);

namespace App\Actions\Feedback;

use App\Domain\Audit\AuditLogger;
use App\Enums\FeedbackStatus;
use App\Models\FeedbackReport;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Super Admin triage of a pilot feedback report (docs/10-PILOT-FEEDBACK.md §7): new status and private notes.
 *
 * `status_changed_at` is set only when the status changes; a status change is audited as
 * `feedback.status_changed` with {status: [from, to]} only (no description, reporter or notes in the log).
 * Notes-only edits are not audited. Also used by the view page to mark a `new` report `seen` when opened.
 */
final class ChangeFeedbackStatus
{
    public const int NOTES_MAX = 5000;

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * @return bool true when the status changed
     *
     * @throws AuthorizationException
     * @throws ValidationException
     */
    public function handle(User $admin, FeedbackReport $report, FeedbackStatus $status, ?string $notes): bool
    {
        Gate::forUser($admin)->authorize('update', $report);

        $notes = $notes === null ? null : trim($notes);
        $notes = $notes === '' ? null : $notes;

        if ($notes !== null && mb_strlen($notes) > self::NOTES_MAX) {
            throw ValidationException::withMessages([
                'admin_notes' => __('validation.max.string', ['attribute' => __('admin.feedback.fields.admin_notes'), 'max' => self::NOTES_MAX]),
            ]);
        }

        $changed = DB::transaction(function () use ($report, $status, $notes): bool {
            $locked = FeedbackReport::query()->whereKey($report->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            $changed = $from !== $status;

            $locked->forceFill([
                'status' => $status,
                'admin_notes' => $notes,
                'status_changed_at' => $changed ? CarbonImmutable::now('UTC') : $locked->status_changed_at,
            ])->save();

            if ($changed) {
                $this->audit->log('feedback.status_changed', $locked, ['status' => [$from->value, $status->value]]);
            }

            return $changed;
        });

        $report->refresh();

        return $changed;
    }
}
