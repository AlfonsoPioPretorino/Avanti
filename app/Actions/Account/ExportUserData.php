<?php

declare(strict_types=1);

namespace App\Actions\Account;

use App\Models\Appointment;
use App\Models\Consent;
use App\Models\Customer;
use App\Models\FeedbackReport;
use App\Models\RatingReport;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopRating;
use App\Models\User;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * GDPR data export (right of access / portability, docs/01-PRODUCT-SPEC.md §4.10): everything Avanti
 * holds about the account as a plain array, serialised to JSON by the caller.
 *
 * Excluded on purpose: password and remember-token hashes, the shops' private records about the
 * customer (customer `notes`, appointment `internal_note`, no-show counters) and any other user's data.
 * Times are ISO 8601: UTC plus the shop-local wall time (shop timezone).
 */
final class ExportUserData
{
    /** 2: ratings and rating reports added (Phase 7). 3: pilot feedback reports added (Phase 8). */
    public const int FORMAT_VERSION = 3;

    /**
     * @return array<string, mixed>
     */
    public function handle(User $user): array
    {
        return [
            'format_version' => self::FORMAT_VERSION,
            'generated_at' => now()->utc()->toIso8601String(),
            'profile' => $this->profile($user),
            'consents' => $this->consents($user),
            'favourites' => $this->favourites($user),
            'shops' => $this->customerProfiles($user),
            'memberships' => $this->memberships($user),
            'ratings' => $this->ratings($user),
            'rating_reports' => $this->ratingReports($user),
            'feedback_reports' => $this->feedbackReports($user),
        ];
    }

    public static function filename(): string
    {
        return 'avanti-dati-'.now()->timezone(DateFormat::DEFAULT_TIMEZONE)->format('Y-m-d').'.json';
    }

    /**
     * @return array<string, mixed>
     */
    private function profile(User $user): array
    {
        return [
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'email' => $user->email,
            'email_verified_at' => $this->utc($user->email_verified_at),
            'phone' => $user->phone,
            'locale' => $user->locale,
            'notify_reminders' => (bool) $user->notify_reminders,
            // Only whether a profile picture exists, never the image itself.
            'has_avatar' => filled($user->avatar_path),
            'created_at' => $this->utc($user->created_at),
        ];
    }

    /**
     * Full, append-only history (oldest first).
     *
     * @return list<array<string, mixed>>
     */
    private function consents(User $user): array
    {
        return $user->consents()->orderBy('created_at')->orderBy('id')->get()
            ->map(fn (Consent $consent): array => [
                'type' => $consent->type->value,
                'granted' => $consent->granted,
                'document_version' => $consent->document_version,
                'ip' => $consent->ip,
                'user_agent' => $consent->user_agent,
                'created_at' => $this->utc($consent->created_at),
            ])->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function favourites(User $user): array
    {
        return $user->favouriteShops()->withTrashed()->get(['shops.id', 'shops.name', 'shops.city'])
            ->map(fn (Shop $shop): array => [
                'shop' => $shop->name,
                'city' => $shop->city,
                'added_at' => $this->pivotTime($shop),
            ])->values()->all();
    }

    /**
     * One entry per shop the user booked with: the contact data the shop holds and the appointments.
     * Profiles the shop deleted are included: the data still exists.
     *
     * @return list<array<string, mixed>>
     */
    private function customerProfiles(User $user): array
    {
        $profiles = $user->customerProfiles()->withTrashed()->orderBy('id')->get();
        $shops = Shop::query()->withTrashed()->whereIn('id', $profiles->pluck('shop_id'))->get()->keyBy('id');

        return $profiles->map(function (Customer $customer) use ($shops): array {
            $shop = $shops->get($customer->shop_id);
            $timezone = $shop instanceof Shop ? $shop->timezone : 'Europe/Rome';

            $appointments = Appointment::query()->withoutGlobalScopes()
                ->where('customer_id', $customer->id)
                ->orderBy('starts_at')
                ->get()
                ->map(fn (Appointment $appointment): array => [
                    'id' => $appointment->ulid,
                    'service' => $appointment->service_name,
                    'duration_minutes' => $appointment->duration_minutes,
                    'starts_at_local' => $appointment->starts_at->timezone($timezone)->toIso8601String(),
                    'ends_at_local' => $appointment->ends_at->timezone($timezone)->toIso8601String(),
                    'starts_at_utc' => $this->utc($appointment->starts_at),
                    'ends_at_utc' => $this->utc($appointment->ends_at),
                    'status' => $appointment->status->value,
                    'price_cents' => $appointment->price_cents,
                    'vat_rate' => $appointment->vat_rate,
                    'customer_note' => $appointment->customer_note,
                    'cancellation_reason' => $appointment->cancellation_reason,
                    'booked_at' => $this->utc($appointment->created_at),
                ])->values()->all();

            return [
                'shop' => $shop?->name,
                'timezone' => $timezone,
                'customer_profile' => [
                    'first_name' => $customer->first_name,
                    'last_name' => $customer->last_name,
                    'email' => $customer->email,
                    'phone' => $customer->phone,
                    'created_at' => $this->utc($customer->created_at),
                ],
                'appointments' => $appointments,
            ];
        })->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function memberships(User $user): array
    {
        $members = $user->memberships()->orderBy('id')->get();
        $shops = Shop::query()->withTrashed()->whereIn('id', $members->pluck('shop_id'))->pluck('name', 'id');

        return $members->map(fn (ShopMember $member): array => [
            'shop' => $shops->get($member->shop_id),
            'role' => $member->role->value,
            'display_name' => $member->display_name,
            'is_active' => $member->is_active,
            'created_at' => $this->utc($member->created_at),
        ])->values()->all();
    }

    /**
     * The user's ratings with the shop's reply (docs/09-RATINGS.md §7), hidden ones included.
     *
     * @return list<array<string, mixed>>
     */
    private function ratings(User $user): array
    {
        $ratings = $user->ratings()->orderBy('created_at')->orderBy('id')->get();
        $shops = Shop::query()->withTrashed()->whereIn('id', $ratings->pluck('shop_id'))->pluck('name', 'id');

        return $ratings->map(fn (ShopRating $rating): array => [
            'shop' => $shops->get($rating->shop_id),
            'stars' => $rating->stars,
            'text' => $rating->body,
            'visit_at_utc' => $this->utc($rating->visited_at),
            'status' => $rating->status->value,
            'hidden_reason' => $rating->hidden_reason,
            'reply' => $rating->reply_body,
            'replied_at' => $this->utc($rating->replied_at),
            'created_at' => $this->utc($rating->created_at),
            'edited_at' => $this->utc($rating->edited_at),
        ])->values()->all();
    }

    /**
     * Reports filed by the user (not the ratings they concern: those are other people's data).
     *
     * @return list<array<string, mixed>>
     */
    private function ratingReports(User $user): array
    {
        return RatingReport::query()
            ->where('reporter_user_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (RatingReport $report): array => [
                'reason' => $report->reason->value,
                'note' => $report->note,
                'resolved' => $report->resolved_at !== null,
                'created_at' => $this->utc($report->created_at),
            ])->values()->all();
    }

    /**
     * Pilot feedback reports sent while logged in (docs/10-PILOT-FEEDBACK.md §8). Not the trails (technical
     * context), nor the Avanti team's triage status and private notes.
     *
     * @return list<array<string, mixed>>
     */
    private function feedbackReports(User $user): array
    {
        return FeedbackReport::query()
            ->where('user_id', $user->id)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (FeedbackReport $report): array => [
                'id' => $report->ulid,
                'type' => $report->type->value,
                'type_label' => $report->type->label(),
                'description' => $report->description,
                'page_url' => $report->page_url,
                'created_at' => $this->utc($report->created_at),
            ])->values()->all();
    }

    /** The favourites pivot has no casts: `created_at` comes back as a UTC string. */
    private function pivotTime(Shop $shop): ?string
    {
        $value = $shop->getRelationValue('pivot')?->getAttribute('created_at');

        return is_string($value) ? $this->utc($value) : null;
    }

    /** DB strings (no cast) are UTC, as everything the app stores. */
    private function utc(CarbonInterface|string|null $date): ?string
    {
        if (is_string($date)) {
            $date = CarbonImmutable::parse($date, 'UTC');
        }

        return $date?->copy()->utc()->toIso8601String();
    }
}
