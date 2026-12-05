<?php

declare(strict_types=1);

namespace App\Filament\Resources\FeedbackReports\Pages;

use App\Filament\Resources\FeedbackReports\FeedbackReportResource;
use Filament\Resources\Pages\ListRecords;

/** No create action: reports come from the floating button only. */
class ListFeedbackReports extends ListRecords
{
    protected static string $resource = FeedbackReportResource::class;
}
