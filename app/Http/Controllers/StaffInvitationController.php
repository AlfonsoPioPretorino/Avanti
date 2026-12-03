<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\Staff\AcceptStaffInvitation;
use App\Actions\Staff\InvalidStaffInvitation;
use App\Domain\Tenancy\ShopScope;
use App\Enums\StaffInvitationState;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Invitation landing page and acceptance. Thin: the rules live in AcceptStaffInvitation.
 * Invalid/expired/tampered links all get the same 403 page (no hint about which part failed).
 */
final class StaffInvitationController extends Controller
{
    public function show(Request $request, int $member, string $token): Response
    {
        $invitation = $this->findInvitation($request, $member);
        $user = $request->user();
        $state = AcceptStaffInvitation::state($invitation, $token, $user instanceof User ? $user : null);

        if ($state === StaffInvitationState::Invalid || $invitation === null) {
            return $this->invalid();
        }

        if (in_array($state, [StaffInvitationState::Guest, StaffInvitationState::Unverified, StaffInvitationState::EmailMismatch], true)) {
            // After login / registration / verification Fortify sends the user back here.
            redirect()->setIntendedUrl($request->fullUrl());
        }

        /** @var Shop $shop */
        $shop = Shop::query()->findOrFail($invitation->shop_id);

        return response()->view('invitations.show', [
            'state' => $state,
            'shop' => $shop,
            'invitation' => $invitation,
            'acceptUrl' => $this->signedUrl('invitations.accept', $request, $member, $token),
        ]);
    }

    public function accept(Request $request, AcceptStaffInvitation $accept, int $member, string $token): Response|RedirectResponse
    {
        $invitation = $this->findInvitation($request, $member);

        if ($invitation === null) {
            return $this->invalid();
        }

        /** @var User $user */
        $user = $request->user();

        try {
            $accepted = $accept->handle($invitation, $token, $user);
        } catch (InvalidStaffInvitation $e) {
            if ($e->state === StaffInvitationState::Invalid) {
                return $this->invalid();
            }

            // State changed since the page was shown (e.g. other account): show the explanation again.
            return redirect()->to($this->signedUrl('invitations.show', $request, $member, $token));
        }

        /** @var Shop $shop */
        $shop = Shop::query()->findOrFail($accepted->shop_id);

        return redirect()->route('shop.dashboard', ['shop' => $shop->slug])
            ->with('toast', ['type' => 'success', 'message' => __('staff.invitation.accepted', ['shop' => $shop->name])]);
    }

    /**
     * The member, only if the link signature is valid and not expired.
     */
    private function findInvitation(Request $request, int $member): ?ShopMember
    {
        if (! $request->hasValidSignature()) {
            return null;
        }

        return ShopMember::query()->withoutGlobalScope(ShopScope::class)->find($member);
    }

    private function invalid(): Response
    {
        return response()->view('invitations.invalid', [], 403);
    }

    /**
     * Same path for page and form, so the original signed query string (kept verbatim) stays valid.
     */
    private function signedUrl(string $route, Request $request, int $member, string $token): string
    {
        return route($route, ['member' => $member, 'token' => $token]).'?'.$request->server->get('QUERY_STRING');
    }
}
