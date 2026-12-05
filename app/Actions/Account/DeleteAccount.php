<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Actions\Rating\DeleteRating;
use App\Domain\Audit\AuditLogger;
use App\Domain\Media\ImageProcessor;
use App\Domain\Tenancy\ShopScope;
use App\Enums\AppointmentStatus;
use App\Enums\ShopRole;
use App\Events\AppointmentCancelled;
use App\Models\Appointment;
use App\Models\AppointmentStatusChange;
use App\Models\Customer;
use App\Models\FeedbackReport;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * GDPR account deletion (docs/01-PRODUCT-SPEC.md §4.10): the account is anonymised and soft-deleted,
 * the shops keep their records ("Cliente eliminato") without personal data. One transaction; re-running
 * it on an already deleted account is a no-op.
 *
 * - Refused while the user is the last active owner of a shop (ownership must be transferred first).
 * - User: placeholder name and email (frees the original email), no phone, random password, flags off.
 * - Customer profiles (all shops): unlinked from the account, name "Cliente eliminato", no email/phone,
 *   shop notes cleared (they may describe the person); no-show counter kept.
 * - Appointments: kept with their snapshots, `customer_note` cleared; future active ones are cancelled
 *   as "by customer" regardless of the notice period, with a history row and AppointmentCancelled.
 * - Memberships: deactivated and unlinked (staff row survives as "staff without login").
 * - Favourites, password reset tokens and database sessions deleted. Consents are kept as legal proof.
 * - Ratings (with the shops' replies) and rating reports deleted, the shops' aggregates recalculated
 *   (docs/09-RATINGS.md §7; DeleteRating::forUser, shop rows locked last, in id order).
 * - Pilot feedback reports: kept for triage but unlinked (`user_id`) with the reporter's name and email wiped
 *   (docs/10-PILOT-FEEDBACK.md §8; the user row is only soft-deleted, so the FK's null-on-delete never fires).
 * - Profile picture: column cleared, file deleted once the (outermost) transaction commits.
 *
 * Lock order customer → member → appointment, as in App\Actions\Booking\BookingGuard.
 */
final class DeleteAccount
{
    public const string EMAIL_DOMAIN = 'anonymised.invalid';

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly ImageProcessor $images,
        private readonly DeleteRating $ratings,
    ) {}

    /**
     * @return bool false when the account was already deleted (nothing to do)
     *
     * @throws ValidationException when the user is the last active owner of a shop
     */
    public function handle(User $user): bool
    {
        $cancelled = DB::transaction(function () use ($user): ?Collection {
            $locked = User::query()->withTrashed()->whereKey($user->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->trashed()) {
                return null;
            }

            $profiles = Customer::query()->withoutGlobalScopes()
                ->where('user_id', $locked->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $memberships = $this->lockMemberships($locked);
            $cancelled = $this->cancelFutureAppointments($locked, $profiles);

            Appointment::query()->withoutGlobalScopes()
                ->whereIn('customer_id', $profiles->modelKeys())
                ->whereNotNull('customer_note')
                ->update(['customer_note' => null]);

            foreach ($profiles as $profile) {
                $profile->forceFill([
                    'user_id' => null,
                    'first_name' => __('account.delete.anonymised.customer_first_name'),
                    'last_name' => __('account.delete.anonymised.customer_last_name'),
                    'email' => null,
                    'phone' => null,
                    'notes' => null,
                ])->save();
            }

            foreach ($memberships as $membership) {
                $membership->forceFill([
                    'user_id' => null,
                    'is_active' => false,
                    'invited_email' => null,
                    'invitation_token' => null,
                ])->save();
            }

            DB::table('favourites')->where('user_id', $locked->id)->delete();
            $ratings = $this->ratings->forUser($locked);
            $feedbackReports = FeedbackReport::query()
                ->where('user_id', $locked->id)
                ->update(['user_id' => null, 'reporter_name' => null, 'reporter_email' => null]);
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();
            DB::table('sessions')->where('user_id', $locked->id)->delete();

            $avatar = $locked->avatar_path;

            $locked->forceFill([
                'first_name' => __('account.delete.anonymised.user_first_name'),
                'last_name' => __('account.delete.anonymised.user_last_name'),
                'email' => 'deleted-'.$locked->id.'@'.self::EMAIL_DOMAIN,
                'email_verified_at' => null,
                'phone' => null,
                'avatar_path' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'notify_reminders' => false,
                'notify_rating_invitations' => false,
                'is_super_admin' => false,
            ])->save();
            $locked->delete();

            if (is_string($avatar) && $avatar !== '') {
                // After the outermost commit (DeleteUser nests this transaction): a rollback keeps the file.
                DB::afterCommit(fn () => $this->images->delete($avatar));
            }

            // Counts only: no personal data in the audit trail.
            $this->audit->log('account.deleted', $locked, [
                'customer_profiles' => $profiles->count(),
                'memberships' => $memberships->count(),
                'cancelled_appointments' => $cancelled->count(),
                'ratings' => $ratings,
                'feedback_reports' => $feedbackReports,
            ]);

            return $cancelled;
        });

        if ($cancelled === null) {
            return false;
        }

        // Dispatched after the commit (AppointmentCancelled implements ShouldDispatchAfterCommit).
        $cancelled->each(fn (Appointment $appointment) => AppointmentCancelled::dispatch($appointment));

        $user->setRawAttributes(User::query()->withTrashed()->findOrFail($user->getKey())->getAttributes(), true);

        return true;
    }

    /**
     * Locks the user's memberships (and the owner rows of their shops) and refuses the deletion while
     * the user is the last active owner of any shop.
     *
     * @return Collection<int, ShopMember>
     *
     * @throws ValidationException
     */
    private function lockMemberships(User $user): Collection
    {
        $memberships = ShopMember::query()->withoutGlobalScope(ShopScope::class)
            ->where('user_id', $user->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $ownedShopIds = $memberships->filter(fn (ShopMember $m): bool => $m->isOwner() && $m->is_active)->pluck('shop_id');

        if ($ownedShopIds->isEmpty()) {
            return $memberships;
        }

        ShopMember::query()->withoutGlobalScope(ShopScope::class)
            ->whereIn('shop_id', $ownedShopIds)
            ->where('role', ShopRole::Owner->value)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $blockingShopIds = $memberships->filter(fn (ShopMember $m): bool => $m->isLastOwner())->pluck('shop_id');

        // Soft-deleted shops do not need an owner any more.
        $blocking = Shop::query()->whereIn('id', $blockingShopIds)->orderBy('name')->pluck('name');

        if ($blocking->isNotEmpty()) {
            throw ValidationException::withMessages([
                'delete_account' => __('account.delete.last_owner', ['shops' => $blocking->implode(', ')]),
            ]);
        }

        return $memberships;
    }

    /**
     * Cancels the active appointments that have not started yet. The notice period does not apply:
     * the customer is leaving, the shop is notified through AppointmentCancelled.
     *
     * @param  Collection<int, Customer>  $profiles
     * @return Collection<int, Appointment>
     */
    private function cancelFutureAppointments(User $user, Collection $profiles): Collection
    {
        $appointments = Appointment::query()->withoutGlobalScopes()
            ->whereIn('customer_id', $profiles->modelKeys())
            ->whereIn('status', AppointmentStatus::activeValues())
            ->where('starts_at', '>', CarbonImmutable::now()->utc())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $reason = __('account.delete.cancellation_reason');

        foreach ($appointments as $appointment) {
            $from = $appointment->status;
            $to = AppointmentStatus::CancelledByCustomer;

            $appointment->forceFill(['status' => $to, 'cancellation_reason' => $reason])->save();

            (new AppointmentStatusChange)->forceFill([
                'shop_id' => $appointment->shop_id,
                'appointment_id' => $appointment->id,
                'from_status' => $from,
                'to_status' => $to,
                'changed_by_user_id' => $user->id,
                'reason' => $reason,
            ])->save();
        }

        return $appointments;
    }
}
