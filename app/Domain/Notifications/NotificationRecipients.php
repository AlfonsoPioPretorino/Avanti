<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Enums\ShopRole;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\ShopMember;
use App\Models\User;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * Who receives Avanti e-mails (docs/01-PRODUCT-SPEC.md §4.8).
 *
 * Customer: the linked account (unless deleted or blocked), otherwise the guest's own e-mail as an
 * on-demand route. Anonymised profiles (no e-mail), soft-deleted profiles and guests without an
 * e-mail get nothing.
 *
 * Shop: active owners plus the assigned member, only members with a login whose account is neither
 * deleted nor blocked; each user once.
 */
final class NotificationRecipients
{
    private function __construct() {}

    public static function customer(Appointment $appointment): User|AnonymousNotifiable|null
    {
        $customer = Customer::query()->withoutGlobalScopes()->find($appointment->customer_id);

        if ($customer === null || $customer->trashed()) {
            return null;
        }

        if ($customer->user_id !== null) {
            $user = User::query()->find($customer->user_id);

            return $user !== null && self::canReceive($user) ? $user : null;
        }

        $email = trim((string) $customer->email);

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return Notification::route('mail', [$email => $customer->full_name]);
    }

    /**
     * @return Collection<int, User>
     */
    public static function shop(Appointment $appointment): Collection
    {
        $userIds = ShopMember::query()
            ->withoutGlobalScopes()
            ->where('shop_id', $appointment->shop_id)
            ->where('is_active', true)
            ->whereNotNull('user_id')
            ->where(fn ($query) => $query
                ->where('role', ShopRole::Owner->value)
                ->orWhere('id', $appointment->shop_member_id))
            ->pluck('user_id');

        return User::query()
            ->whereIn('id', $userIds->unique()->all())
            ->whereNull('blocked_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * Active shop owners with a usable account (holiday reminders).
     *
     * @return Collection<int, User>
     */
    public static function owners(int $shopId): Collection
    {
        $userIds = ShopMember::query()
            ->withoutGlobalScopes()
            ->where('shop_id', $shopId)
            ->where('is_active', true)
            ->where('role', ShopRole::Owner->value)
            ->whereNotNull('user_id')
            ->pluck('user_id');

        return User::query()->whereIn('id', $userIds->unique()->all())->whereNull('blocked_at')->orderBy('id')->get();
    }

    /** Deleted (anonymised) and blocked accounts never receive e-mails. */
    public static function canReceive(User $user): bool
    {
        return ! $user->trashed() && ! $user->isBlocked();
    }
}
