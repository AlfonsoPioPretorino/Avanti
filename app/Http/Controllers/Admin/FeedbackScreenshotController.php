<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\FeedbackReport;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Screenshot of a pilot feedback report (docs/10-PILOT-FEEDBACK.md §7), streamed from the private disk to
 * active Super Admins only, never cached by browsers or proxies. Outside Filament's routes on purpose.
 */
final class FeedbackScreenshotController
{
    public function __invoke(Request $request, FeedbackReport $feedbackReport): StreamedResponse
    {
        $user = $request->user();
        abort_unless($user instanceof User && Gate::forUser($user)->allows('view', $feedbackReport), 403);

        $path = $feedbackReport->screenshot_path;
        $disk = Storage::disk(FeedbackReport::DISK);
        abort_unless(is_string($path) && $path !== '' && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
