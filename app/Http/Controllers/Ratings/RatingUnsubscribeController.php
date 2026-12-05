<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ratings;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Opt-out from the rating e-mails (invitation + owner reply) from the signed link in their footer, without
 * logging in (docs/09-RATINGS.md §5). GET only shows the question: mail scanners that open links must not
 * change anything; the POST (same signed URL) turns `notify_rating_invitations` off.
 */
final class RatingUnsubscribeController extends Controller
{
    public function show(Request $request, int $user): View
    {
        $this->account($user);

        return view('ratings.unsubscribe', ['action' => $request->fullUrl(), 'done' => false]);
    }

    public function store(int $user): View
    {
        $this->account($user)->forceFill(['notify_rating_invitations' => false])->save();

        return view('ratings.unsubscribe', ['action' => null, 'done' => true]);
    }

    private function account(int $id): User
    {
        $user = User::query()->find($id);
        abort_if($user === null, 404);

        return $user;
    }
}
