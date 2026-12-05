<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeedbackReports\Pages;

use App\Actions\Feedback\ChangeFeedbackStatus;
use App\Enums\FeedbackStatus;
use App\Filament\Resources\FeedbackReports\Actions\FeedbackReportActions;
use App\Filament\Resources\FeedbackReports\FeedbackReportResource;
use App\Models\FeedbackReport;
use App\Models\User;
use Filament\Resources\Pages\ViewRecord;

class ViewFeedbackReport extends ViewRecord
{
    protected static string $resource = FeedbackReportResource::class;

    /** Opening a `new` report marks it `seen` (audited like any status change), after the access check. */
    public function mount(int|string $record): void
    {
        parent::mount($record);

        $report = $this->getRecord();
        $admin = auth()->user();

        if ($report instanceof FeedbackReport && $admin instanceof User && $report->status === FeedbackStatus::New) {
            app(ChangeFeedbackStatus::class)->handle($admin, $report, FeedbackStatus::Seen, $report->admin_notes);
        }
    }

    protected function getHeaderActions(): array
    {
        return FeedbackReportActions::all(redirectAfterDelete: true);
    }

    protected function resolveRecord(int|string $key): FeedbackReport
    {
        /** @var FeedbackReport $report */
        $report = parent::resolveRecord($key);

        return $report->load(['user:id,email,deleted_at', 'shop:id,name,deleted_at']);
    }
}
