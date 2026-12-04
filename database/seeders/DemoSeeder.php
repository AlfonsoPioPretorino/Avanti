<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Booking\CancelAppointment;
use App\Actions\Booking\ChangeAppointmentStatus;
use App\Actions\Booking\CreateAppointment;
use App\Actions\Consent\RecordConsent;
use App\Actions\Customer\CreateGuestCustomer;
use App\Actions\Customer\ResolveCustomerForUser;
use App\Actions\Hours\CreateClosure;
use App\Actions\Hours\CreateTimeOff;
use App\Actions\Hours\SaveOpeningHours;
use App\Actions\Hours\SaveWorkingHours;
use App\Actions\Onboarding\PublishShop;
use App\Actions\Service\CreateService;
use App\Actions\Service\CreateServiceCategory;
use App\Actions\Shop\UpdateBookingSettings;
use App\Actions\Staff\StaffDefaults;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Domain\Hours\LocalDateTime;
use App\Domain\Hours\WeeklySchedule;
use App\Domain\Shop\BookingSettings;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ClosureSource;
use App\Enums\ConsentType;
use App\Enums\ShopRole;
use App\Enums\ShopStatus;
use App\Enums\StaffPermission;
use App\Events\AppointmentBooked;
use App\Events\AppointmentCancelled;
use App\Events\AppointmentRescheduled;
use App\Events\AppointmentStatusChanged;
use App\Models\Appointment;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\User;
use App\Support\ItalianHolidays;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo data for presentations and manual testing: 3 realistic, invented Italian shops (barber in
 * Milano, beauty centre in Bologna with manual approval, physiotherapy studio in Roma — a health
 * category), each with an owner, a staff member with login and one without, opening/working hours
 * with breaks, a holiday closure, service categories and services, plus ~2 weeks of past and ~2 weeks
 *
 * of future appointments for demo customers. All logins: `*@demo.avanti.test`, password `password`.
 *
 * NOT called by DatabaseSeeder. Run: `php artisan db:seed --class=DemoSeeder` (needs the categories,
 * which it seeds when missing).
 *
 * Idempotent: users are created only when missing, shops are set up only once (identified by slug and
 * an owner with a demo email; a shop with the same slug owned by someone else is left alone). Every run
 * rebuilds the demo shops' appointments around "now", so the calendar always has a past and a future.
 * Nothing outside the demo shops and demo users is read or changed.
 *
 * Appointments go through the booking actions, so they are valid (no overlaps, history rows, counters):
 * - future ones through CreateAppointment (online for some registered customers, so the manual-approval
 *   shop gets pending requests; otherwise manual within working hours); a few are then cancelled;
 * - past ones through CreateAppointment as manual bookings with `overrideAvailability` (the engine
 *   refuses past times otherwise; overlaps are still checked), then ChangeAppointmentStatus
 *   (completed / no-show) or CancelAppointment. Past cancellations are "by the shop": a customer
 *   cancellation is refused after the notice period. History rows carry the seeding time.
 * Appointment events are faked while seeding so no notification is queued for demo data.
 *
 * @phpstan-type Ranges array<int, list<array{0: string, 1: string}>>
 * @phpstan-type MemberSpec array{display_name: string, user?: array{0: string, 1: string, 2: string}, hours: Ranges|null}
 * @phpstan-type ServiceRow array{0: string, 1: string, 2: int, 3: int, 4: int, 5: string, 6: string, 7: list<string>}
 * @phpstan-type ShopSpec array{
 *     slug: string, name: string, category: string, description: string,
 *     address: array{0: string, 1: string, 2: string, 3: string}, phone: string, email: string, accent_color: string,
 *     booking_settings: array<string, bool|int>, opening_hours: Ranges, members: array<string, MemberSpec>,
 *     service_categories: array<string, list<ServiceRow>>, customers: list<int>, guests: list<array{0: string, 1: string, 2: string}>
 * }
 */
class DemoSeeder extends Seeder
{
    public const string EMAIL_DOMAIN = 'demo.avanti.test';

    public const string PASSWORD = 'password';

    /** Days of appointments before and after today (shop-local). */
    public const int DAYS_BACK = 14;

    public const int DAYS_AHEAD = 14;

    private Randomizer $random;

    private string $passwordHash;

    /** @var list<array{shop: string, slug: string, owner: string, staff: string}> */
    private array $summary = [];

    public function run(): void
    {
        $this->random = new Randomizer(new Mt19937(20261203));
        $this->passwordHash = Hash::make(self::PASSWORD);

        if (Category::query()->count() === 0) {
            $this->call(CategorySeeder::class);
        }

        $dispatcher = Event::getFacadeRoot();
        $modelDispatcher = Model::getEventDispatcher();
        Event::fake([AppointmentBooked::class, AppointmentCancelled::class, AppointmentRescheduled::class, AppointmentStatusChanged::class]);

        try {
            $customers = array_map(fn (array $person): User => $this->user(...$person), self::CUSTOMERS);

            foreach (self::shops() as $spec) {
                $this->seedShop($spec, $customers);
            }
        } finally {
            Event::swap($dispatcher);

            if ($modelDispatcher !== null) {
                Model::setEventDispatcher($modelDispatcher);
            }
        }

        $this->printSummary($customers);
    }

    /**
     * @param  ShopSpec  $spec
     * @param  list<User>  $customers
     */
    private function seedShop(array $spec, array $customers): void
    {
        $shop = Shop::query()->withTrashed()->where('slug', $spec['slug'])->first();

        if ($shop !== null && ! $this->isDemoShop($shop)) {
            $this->command?->warn("Skipping {$spec['slug']}: the slug belongs to a shop that is not demo data.");

            return;
        }

        if ($shop?->trashed()) {
            $this->command?->warn("Skipping {$spec['slug']}: the demo shop was deleted.");

            return;
        }

        $shop ??= $this->createShop($spec);

        app(CurrentShop::class)->runAs($shop, function () use ($shop, $spec, $customers): void {
            $this->ensureNextHolidayClosure($shop);
            $this->rebuildAppointments($shop, $spec, $customers);
        });

        $owner = $shop->owners()->with('user')->first()?->user;
        $staff = $shop->members()->where('role', ShopRole::Staff->value)->whereNotNull('user_id')->with('user')->first()?->user;

        $this->summary[] = [
            'shop' => $shop->name,
            'slug' => $shop->slug,
            'owner' => $owner === null ? '—' : $owner->email,
            'staff' => $staff === null ? '—' : $staff->email,
        ];
    }

    private function isDemoShop(Shop $shop): bool
    {
        return $shop->members()
            ->whereHas('user', fn ($query) => $query->where('email', 'like', '%@'.self::EMAIL_DOMAIN))
            ->where('role', ShopRole::Owner->value)
            ->exists();
    }

    /**
     * @param  ShopSpec  $spec
     */
    private function createShop(array $spec): Shop
    {
        $category = Category::query()->where('slug', $spec['category'])->firstOrFail();
        $ownerUser = $this->user(...$spec['members']['owner']['user']);

        return DB::transaction(function () use ($spec, $category, $ownerUser): Shop {
            $shop = new Shop([
                'category_id' => $category->id,
                'name' => $spec['name'],
                'slug' => $spec['slug'],
                'description' => $spec['description'],
                'address_line' => $spec['address'][0],
                'postal_code' => $spec['address'][1],
                'city' => $spec['address'][2],
                'province' => $spec['address'][3],
                'country' => 'IT',
                'phone' => $spec['phone'],
                'email' => $spec['email'],
                'timezone' => 'Europe/Rome',
                'accent_color' => $spec['accent_color'],
                'booking_settings' => BookingSettings::defaults(),
            ]);
            $shop->forceFill(['status' => ShopStatus::Draft, 'is_published' => false])->save();

            return app(CurrentShop::class)->runAs($shop, function () use ($shop, $spec, $ownerUser): Shop {
                app(UpdateBookingSettings::class)->handle($shop, $spec['booking_settings']);
                app(SaveOpeningHours::class)->handle($shop, WeeklySchedule::fromArray(self::schedule($spec['opening_hours'])));

                $members = [];

                foreach ($spec['members'] as $key => $memberSpec) {
                    $user = $key === 'owner' ? $ownerUser : (isset($memberSpec['user']) ? $this->user(...$memberSpec['user']) : null);
                    $members[$key] = $this->createMember($shop, $memberSpec, $user, $key === 'owner' ? ShopRole::Owner : ShopRole::Staff);

                    if ($memberSpec['hours'] !== null) {
                        app(SaveWorkingHours::class)->handle($members[$key], WeeklySchedule::fromArray(self::schedule($memberSpec['hours'])));
                    }
                }

                foreach ($spec['service_categories'] as $categoryName => $services) {
                    $serviceCategory = app(CreateServiceCategory::class)->handle($shop, $categoryName);

                    foreach ($services as [$name, $description, $duration, $before, $after, $price, $vat, $staffKeys]) {
                        app(CreateService::class)->handle($shop, [
                            'name' => $name,
                            'description' => $description,
                            'service_category_id' => $serviceCategory->id,
                            'duration_minutes' => $duration,
                            'buffer_before_minutes' => $before,
                            'buffer_after_minutes' => $after,
                            'price' => $price,
                            'vat_rate' => $vat,
                            'is_active' => true,
                            'staff' => array_map(fn (string $memberKey): int => $members[$memberKey]->id, $staffKeys),
                        ]);
                    }
                }

                // A planned absence next week for the staff member with a login.
                $absent = $members['staff'];
                $day = CarbonImmutable::now($shop->timezone)->addWeek()->startOfWeek()->addDays(2)->format('Y-m-d');
                app(CreateTimeOff::class)->handle($absent, $day, '09:00', $day, '13:00', __('demo.time_off_reason'));

                app(PublishShop::class)->handle($ownerUser, $shop);

                return $shop->refresh();
            });
        });
    }

    /**
     * @param  MemberSpec  $spec
     */
    private function createMember(Shop $shop, array $spec, ?User $user, ShopRole $role): ShopMember
    {
        $member = new ShopMember([
            'display_name' => $spec['display_name'],
            'permissions' => $role === ShopRole::Owner ? [] : StaffPermission::defaults(),
            'calendar_color' => StaffDefaults::nextCalendarColor($shop),
            'is_bookable' => true,
            'is_active' => true,
            'sort_order' => StaffDefaults::nextSortOrder($shop),
        ]);
        $member->forceFill([
            'shop_id' => $shop->id,
            'user_id' => $user?->id,
            'role' => $role,
            'invitation_accepted_at' => $user === null ? null : CarbonImmutable::now(),
        ])->save();

        return $member;
    }

    /**
     * The next national holiday (from today, shop-local) as an accepted holiday closure. Idempotent.
     */
    private function ensureNextHolidayClosure(Shop $shop): void
    {
        $today = CarbonImmutable::now($shop->timezone)->format('Y-m-d');
        $year = (int) substr($today, 0, 4);

        foreach ([...ItalianHolidays::forYear($year), ...ItalianHolidays::forYear($year + 1)] as $holiday) {
            $date = $holiday['date']->format('Y-m-d');

            if ($date > $today) {
                app(CreateClosure::class)->handle($shop, $date, $date, $holiday['name'], ClosureSource::Holiday);

                return;
            }
        }
    }

    /**
     * Deletes the shop's appointments (and their history) and books new ones around now.
     *
     * @param  ShopSpec  $spec
     * @param  list<User>  $customerUsers
     */
    private function rebuildAppointments(Shop $shop, array $spec, array $customerUsers): void
    {
        DB::transaction(function () use ($shop): void {
            DB::table('appointment_status_changes')->where('shop_id', $shop->id)->delete();
            DB::table('appointments')->where('shop_id', $shop->id)->delete();
            DB::table('customers')->where('shop_id', $shop->id)->update(['no_show_count' => 0]);
        });

        $customers = $this->customersFor($shop, $spec, $customerUsers);
        $owner = $shop->owners()->with('user')->firstOrFail()->user;
        $members = $shop->members()->where('is_active', true)->where('is_bookable', true)->orderBy('sort_order')->get();
        $services = $shop->services()->where('is_active', true)->with('staff')->get();
        $closed = $shop->closures()->get()->flatMap(fn ($closure) => self::dateRange($closure->starts_on, $closure->ends_on))->all();
        $now = CarbonImmutable::now();
        $today = $now->setTimezone($shop->timezone)->startOfDay();

        for ($offset = -self::DAYS_BACK; $offset <= self::DAYS_AHEAD; $offset++) {
            $date = $today->addDays($offset);

            if (in_array($date->format('Y-m-d'), $closed, true)) {
                continue;
            }

            foreach ($members as $member) {
                $memberServices = $services->filter(fn (Service $service): bool => $service->staff->contains('id', $member->id))->values();

                if ($memberServices->isEmpty()) {
                    continue;
                }

                foreach (self::workingRanges($spec, $member, $date->dayOfWeekIso) as [$from, $to]) {
                    $cursor = LocalDateTime::toUtc($date->format('Y-m-d'), $from, $shop->timezone);
                    $end = LocalDateTime::toUtc($date->format('Y-m-d'), $to, $shop->timezone);

                    while ($cursor->lessThan($end)) {
                        /** @var Service $service */
                        $service = $memberServices[$this->random->getInt(0, $memberServices->count() - 1)];
                        $startsAt = $cursor->addMinutes($service->buffer_before_minutes);
                        $blockedEnd = $startsAt->addMinutes($service->duration_minutes + $service->buffer_after_minutes);

                        if ($blockedEnd->greaterThan($end)) {
                            break;
                        }

                        // Busier in the past (so the history looks lived in) than in the future.
                        $busy = $startsAt->lessThan($now) ? 0.65 : 0.45;

                        if ($this->random->nextFloat() < $busy) {
                            $customer = $customers[$this->random->getInt(0, count($customers) - 1)];
                            $this->book($shop, $service, $member, $customer, $startsAt, $owner, $now);
                            $cursor = self::roundUpToQuarter($blockedEnd);
                        } else {
                            $cursor = $cursor->addMinutes($this->random->getInt(1, 2) * 15);
                        }
                    }
                }
            }
        }
    }

    private function book(Shop $shop, Service $service, ShopMember $member, Customer $customer, CarbonImmutable $startsAt, User $owner, CarbonImmutable $now): void
    {
        $create = app(CreateAppointment::class);

        try {
            if ($startsAt->lessThan($now)) {
                $appointment = $create->handle($service, $customer, $startsAt, $member, AppointmentSource::Manual, $owner, overrideAvailability: true);
                $this->settlePast($appointment, $owner, $now);

                return;
            }

            $appointment = null;
            $customerUser = $customer->user_id === null ? null : User::query()->find($customer->user_id);

            if ($customerUser !== null && $this->random->nextFloat() < 0.5) {
                try {
                    $appointment = $create->handle($service, $customer, $startsAt, $member, AppointmentSource::Online, $customerUser, $this->customerNote());
                } catch (SlotNoLongerAvailable|BookingRuleViolation) {
                    $appointment = null; // e.g. the 3-future-bookings limit or the lead time: book it from the desk.
                }
            }

            $appointment ??= $create->handle($service, $customer, $startsAt, $member, AppointmentSource::Manual, $owner);
            $this->settleFuture($shop, $appointment, $owner, $customerUser, $now);
        } catch (SlotNoLongerAvailable|BookingRuleViolation) {
            // Time off, closure or an overlap: just leave the time free.
        }
    }

    private function settlePast(Appointment $appointment, User $owner, CarbonImmutable $now): void
    {
        $roll = $this->random->nextFloat();

        // Today's appointments that just ended are sometimes still to be marked by the shop.
        if ($appointment->ends_at->greaterThan($now->subHours(3)) && $roll < 0.5) {
            return;
        }

        match (true) {
            $roll < 0.08 => app(CancelAppointment::class)->handle($appointment, $owner, false, __('demo.cancellation_reasons.shop')),
            $roll < 0.15 => app(ChangeAppointmentStatus::class)->handle($appointment, AppointmentStatus::NoShow, $owner),
            default => app(ChangeAppointmentStatus::class)->handle($appointment, AppointmentStatus::Completed, $owner),
        };
    }

    private function settleFuture(Shop $shop, Appointment $appointment, User $owner, ?User $customerUser, CarbonImmutable $now): void
    {
        $roll = $this->random->nextFloat();

        if ($roll < 0.08) {
            $byCustomer = $customerUser !== null
                && $appointment->starts_at->greaterThan($now->addHours($shop->booking_settings->cancellationNoticeHours + 1));

            app(CancelAppointment::class)->handle(
                $appointment,
                $byCustomer ? $customerUser : $owner,
                $byCustomer,
                __($byCustomer ? 'demo.cancellation_reasons.customer' : 'demo.cancellation_reasons.shop'),
            );

            return;
        }

        // Manual approval: the shop has already confirmed part of the online requests.
        if ($appointment->status === AppointmentStatus::Pending && $roll < 0.5) {
            app(ChangeAppointmentStatus::class)->handle($appointment, AppointmentStatus::Confirmed, $owner);
        }
    }

    private function customerNote(): ?string
    {
        $notes = __('demo.customer_notes');

        if (! is_array($notes) || $this->random->nextFloat() > 0.25) {
            return null;
        }

        $note = $notes[$this->random->getInt(0, count($notes) - 1)];

        return is_string($note) ? $note : null;
    }

    /**
     * Profiles of the demo customers in this shop (created on demand, like a first booking) plus the
     * shop's guests (customers without an account, created by the shop).
     *
     * @param  ShopSpec  $spec
     * @param  list<User>  $customerUsers
     * @return list<Customer>
     */
    private function customersFor(Shop $shop, array $spec, array $customerUsers): array
    {
        $customers = [];

        foreach ($spec['customers'] as $index) {
            $customers[] = app(ResolveCustomerForUser::class)->handle($shop, $customerUsers[$index]);
        }

        foreach ($spec['guests'] as [$firstName, $lastName, $phone]) {
            $existing = Customer::query()->where('shop_id', $shop->id)->whereNull('user_id')
                ->where('first_name', $firstName)->where('last_name', $lastName)->first();

            $customers[] = $existing ?? app(CreateGuestCustomer::class)->handle($shop, [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => $phone,
            ]);
        }

        return $customers;
    }

    /**
     * A verified demo account (created once, never modified afterwards), with the registration consents.
     */
    private function user(string $firstName, string $lastName, string $localPart): User
    {
        $email = $localPart.'@'.self::EMAIL_DOMAIN;
        $existing = User::query()->withTrashed()->where('email', $email)->first();

        if ($existing !== null) {
            return $existing;
        }

        $user = new User([
            'first_name' => $firstName,
            'last_name' => $lastName,
            'email' => $email,
            'locale' => 'it',
            'notify_reminders' => true,
        ]);
        $user->forceFill([
            'password' => $this->passwordHash,
            'email_verified_at' => CarbonImmutable::now(),
            'remember_token' => Str::random(10),
        ])->save();

        foreach ([ConsentType::Terms, ConsentType::Privacy] as $type) {
            app(RecordConsent::class)->handle($user, $type, true);
        }

        return $user;
    }

    /**
     * @param  ShopSpec  $spec
     * @return list<array{0: string, 1: string}>
     */
    private static function workingRanges(array $spec, ShopMember $member, int $isoDay): array
    {
        $memberSpec = array_values(array_filter($spec['members'], fn (array $m): bool => $m['display_name'] === $member->display_name))[0] ?? null;
        $hours = $memberSpec['hours'] ?? null;

        return ($hours ?? $spec['opening_hours'])[$isoDay] ?? [];
    }

    /**
     * @param  array<int, list<array{0: string, 1: string}>>  $days
     * @return array<int, array<int, array{start: string, end: string}>>
     */
    private static function schedule(array $days): array
    {
        return array_map(
            fn (array $ranges): array => array_map(fn (array $range): array => ['start' => $range[0], 'end' => $range[1]], $ranges),
            $days,
        );
    }

    /**
     * @return list<string>
     */
    private static function dateRange(mixed $from, mixed $to): array
    {
        $start = CarbonImmutable::parse($from instanceof \DateTimeInterface ? $from->format('Y-m-d') : (string) $from);
        $end = CarbonImmutable::parse($to instanceof \DateTimeInterface ? $to->format('Y-m-d') : (string) $to);
        $dates = [];

        for ($day = $start; $day->lessThanOrEqualTo($end); $day = $day->addDay()) {
            $dates[] = $day->format('Y-m-d');
        }

        return $dates;
    }

    private static function roundUpToQuarter(CarbonImmutable $at): CarbonImmutable
    {
        $minutes = (int) $at->format('i');
        $rest = $minutes % 15;

        return $rest === 0 ? $at->setSecond(0) : $at->addMinutes(15 - $rest)->setSecond(0);
    }

    /**
     * @param  list<User>  $customers
     */
    private function printSummary(array $customers): void
    {
        if ($this->command === null) {
            return;
        }

        $this->command->newLine();
        $this->command->info('Avanti demo data ready. Password for every demo login: '.self::PASSWORD);
        $this->command->table(
            ['Shop', 'Public page', 'Dashboard', 'Owner', 'Staff'],
            array_map(fn (array $row): array => [
                $row['shop'],
                url('/s/'.$row['slug']),
                url('/gestione/'.$row['slug']),
                $row['owner'],
                $row['staff'],
            ], $this->summary),
        );
        $this->command->line('Customers: '.implode(', ', array_map(fn (User $user): string => $user->email, $customers)));
        $this->command->line('My appointments: '.url('/account/appuntamenti'));
    }

    /** Demo customers: [first name, last name, email local part]. All names are invented. */
    private const array CUSTOMERS = [
        ['Giorgia', 'Colombo', 'giorgia.colombo'],
        ['Matteo', 'Ricci', 'matteo.ricci'],
        ['Elisa', 'Fontana', 'elisa.fontana'],
        ['Tommaso', 'Greco', 'tommaso.greco'],
        ['Valentina', 'Marino', 'valentina.marino'],
        ['Simone', 'Gallo', 'simone.gallo'],
        ['Francesca', 'Lombardi', 'francesca.lombardi'],
        ['Riccardo', 'Costa', 'riccardo.costa'],
    ];

    /**
     * The three demo shops. Services: [name, description, duration, buffer before, buffer after,
     * price in euros ("" = on request), VAT rate, member keys]. Hours: ISO day => [[from, to], …];
     * a member with `hours` null inherits the opening hours.
     *
     * @return list<ShopSpec>
     */
    private static function shops(): array
    {
        return [
            [
                'slug' => 'barberia-del-naviglio',
                'name' => 'Barberia del Naviglio',
                'category' => 'barbiere',
                'description' => 'Barberia di quartiere sul Naviglio Grande: tagli classici e moderni, rasatura con panno caldo e cura della barba. Su appuntamento, senza attese.',
                'address' => ['Alzaia Naviglio Grande 64', '20144', 'Milano', 'MI'],
                'phone' => '+390289000101',
                'email' => 'info@'.self::EMAIL_DOMAIN,
                'accent_color' => '#1E3A5F',
                'booking_settings' => ['auto_confirm' => true, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 45, 'cancellation_notice_hours' => 12, 'min_lead_time_minutes' => 60],
                'opening_hours' => [
                    2 => [['09:00', '13:00'], ['14:30', '19:30']],
                    3 => [['09:00', '13:00'], ['14:30', '19:30']],
                    4 => [['09:00', '13:00'], ['14:30', '19:30']],
                    5 => [['09:00', '13:00'], ['14:30', '19:30']],
                    6 => [['09:00', '18:00']],
                ],
                'members' => [
                    'owner' => ['display_name' => 'Marco', 'user' => ['Marco', 'Ferrante', 'marco.ferrante'], 'hours' => null],
                    'staff' => ['display_name' => 'Luca', 'user' => ['Luca', 'Bassi', 'luca.bassi'], 'hours' => [
                        2 => [['14:30', '19:30']],
                        3 => [['09:00', '13:00'], ['14:30', '19:30']],
                        4 => [['09:00', '13:00'], ['14:30', '19:30']],
                        5 => [['09:00', '13:00'], ['14:30', '19:30']],
                        6 => [['09:00', '13:00'], ['14:00', '18:00']],
                    ]],
                    'extra' => ['display_name' => 'Davide', 'hours' => [
                        5 => [['14:30', '19:30']],
                        6 => [['09:00', '13:00'], ['14:00', '18:00']],
                    ]],
                ],
                'service_categories' => [
                    'Capelli' => [
                        ['Taglio uomo', 'Taglio con forbici e macchinetta, lavaggio e styling.', 30, 0, 0, '22', '22', ['owner', 'staff', 'extra']],
                        ['Taglio e shampoo', 'Shampoo, taglio su misura e piega.', 45, 0, 0, '26', '22', ['owner', 'staff']],
                        ['Taglio bambino', 'Per i più piccoli fino a 12 anni.', 20, 0, 0, '15', '22', ['owner', 'staff', 'extra']],
                    ],
                    'Barba' => [
                        ['Regolazione barba', 'Rifinitura e contorni con rasoio.', 20, 0, 0, '12', '22', ['owner', 'staff', 'extra']],
                        ['Rasatura con panno caldo', 'Rasatura tradizionale con panno caldo e balsamo.', 30, 0, 5, '18', '22', ['owner', 'staff']],
                    ],
                    'Pacchetti' => [
                        ['Taglio e barba', 'Taglio uomo e regolazione barba.', 50, 0, 0, '32', '22', ['owner', 'staff']],
                        ['Trattamento cuoio capelluto', 'Scrub e massaggio con lozione rinforzante.', 25, 0, 5, '20', '22', ['owner']],
                    ],
                ],
                'customers' => [0, 1, 3, 5, 7],
                'guests' => [['Giovanni', 'Sartori', '333 100 2001'], ['Alberto', 'Bellini', '333 100 2002']],
            ],
            [
                'slug' => 'centro-estetico-iris',
                'name' => 'Centro Estetico Iris',
                'category' => 'centro-estetico',
                'description' => 'Trattamenti viso e corpo, manicure e pedicure in un ambiente rilassante nel centro di Bologna. Le richieste di prenotazione vengono confermate dal centro.',
                'address' => ['Via del Pratello 27', '40122', 'Bologna', 'BO'],
                'phone' => '+390510000202',
                'email' => 'iris@'.self::EMAIL_DOMAIN,
                'accent_color' => '#7A3E6D',
                'booking_settings' => ['auto_confirm' => false, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 60, 'cancellation_notice_hours' => 24, 'min_lead_time_minutes' => 120],
                'opening_hours' => [
                    1 => [['14:00', '19:00']],
                    2 => [['09:30', '13:00'], ['14:00', '19:30']],
                    3 => [['09:30', '13:00'], ['14:00', '19:30']],
                    4 => [['09:30', '13:00'], ['14:00', '19:30']],
                    5 => [['09:30', '13:00'], ['14:00', '19:30']],
                    6 => [['09:00', '17:00']],
                ],
                'members' => [
                    'owner' => ['display_name' => 'Chiara', 'user' => ['Chiara', 'Martelli', 'chiara.martelli'], 'hours' => [
                        2 => [['09:30', '13:00'], ['14:00', '19:30']],
                        3 => [['09:30', '13:00'], ['14:00', '19:30']],
                        4 => [['09:30', '13:00'], ['14:00', '19:30']],
                        5 => [['09:30', '13:00'], ['14:00', '19:30']],
                        6 => [['09:00', '13:00']],
                    ]],
                    'staff' => ['display_name' => 'Federica', 'user' => ['Federica', 'Lodi', 'federica.lodi'], 'hours' => [
                        1 => [['14:00', '19:00']],
                        3 => [['09:30', '13:00'], ['14:00', '19:30']],
                        4 => [['09:30', '13:00'], ['14:00', '19:30']],
                        5 => [['14:00', '19:30']],
                        6 => [['09:00', '17:00']],
                    ]],
                    'extra' => ['display_name' => 'Sofia', 'hours' => [
                        2 => [['14:00', '19:30']],
                        4 => [['14:00', '19:30']],
                        6 => [['09:00', '13:00']],
                    ]],
                ],
                'service_categories' => [
                    'Viso' => [
                        ['Pulizia viso', 'Pulizia profonda con vapore, estrazione e maschera lenitiva.', 60, 0, 10, '55', '22', ['owner', 'staff']],
                        ['Trattamento viso idratante', 'Maschera idratante e massaggio viso.', 45, 0, 10, '48', '22', ['owner', 'staff']],
                    ],
                    'Mani e piedi' => [
                        ['Manicure', 'Limatura, cuticole e smalto classico.', 40, 0, 5, '25', '22', ['owner', 'staff', 'extra']],
                        ['Semipermanente mani', 'Applicazione smalto semipermanente.', 60, 0, 5, '35', '22', ['staff', 'extra']],
                        ['Pedicure estetico', 'Pediluvio, cura delle unghie e smalto.', 50, 0, 10, '35', '22', ['owner', 'extra']],
                    ],
                    'Corpo' => [
                        ['Massaggio rilassante', 'Massaggio total body con oli caldi.', 50, 5, 10, '50', '22', ['owner', 'staff']],
                        ['Ceretta gambe complete', 'Ceretta tiepida su gambe complete.', 40, 0, 5, '30', '22', ['staff', 'extra']],
                    ],
                ],
                'customers' => [0, 2, 4, 6],
                'guests' => [['Laura', 'Benedetti', '333 100 2003'], ['Marta', 'Pellegrini', '333 100 2004'], ['Silvia', 'Ferraris', '333 100 2005']],
            ],
            [
                'slug' => 'studio-fisioterapia-tevere',
                'name' => 'Studio di Fisioterapia Tevere',
                'category' => 'fisioterapista',
                'description' => 'Fisioterapia, terapia manuale e rieducazione posturale a Roma. Prima visita con valutazione e piano di trattamento personalizzato.',
                'address' => ['Via Ostiense 210', '00146', 'Roma', 'RM'],
                'phone' => '+390600000303',
                'email' => 'tevere@'.self::EMAIL_DOMAIN,
                'accent_color' => '#0E7490',
                'booking_settings' => ['auto_confirm' => true, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 90, 'cancellation_notice_hours' => 24, 'min_lead_time_minutes' => 240, 'max_future_bookings_per_customer' => 5],
                'opening_hours' => [
                    1 => [['08:30', '13:00'], ['14:00', '19:30']],
                    2 => [['08:30', '13:00'], ['14:00', '19:30']],
                    3 => [['08:30', '13:00'], ['14:00', '19:30']],
                    4 => [['08:30', '13:00'], ['14:00', '19:30']],
                    5 => [['08:30', '13:00'], ['14:00', '19:30']],
                    6 => [['09:00', '13:00']],
                ],
                'members' => [
                    'owner' => ['display_name' => 'Dott. Andrea Valli', 'user' => ['Andrea', 'Valli', 'andrea.valli'], 'hours' => [
                        1 => [['08:30', '13:00'], ['14:00', '18:00']],
                        2 => [['08:30', '13:00']],
                        3 => [['08:30', '13:00'], ['14:00', '18:00']],
                        4 => [['14:00', '19:30']],
                        5 => [['08:30', '13:00'], ['14:00', '18:00']],
                    ]],
                    'staff' => ['display_name' => 'Dott.ssa Elisa Moretti', 'user' => ['Elisa', 'Moretti', 'elisa.moretti'], 'hours' => [
                        1 => [['14:00', '19:30']],
                        2 => [['08:30', '13:00'], ['14:00', '19:30']],
                        4 => [['08:30', '13:00'], ['14:00', '19:30']],
                        5 => [['14:00', '19:30']],
                        6 => [['09:00', '13:00']],
                    ]],
                    'extra' => ['display_name' => 'Dott. Paolo Rinaldi', 'hours' => [
                        2 => [['14:00', '19:30']],
                        3 => [['14:00', '19:30']],
                        5 => [['08:30', '13:00']],
                    ]],
                ],
                'service_categories' => [
                    'Valutazione' => [
                        ['Prima visita fisioterapica', 'Anamnesi, valutazione funzionale e piano di trattamento.', 45, 0, 15, '60', '0', ['owner', 'staff']],
                    ],
                    'Terapie' => [
                        ['Seduta di fisioterapia', 'Esercizio terapeutico e terapia manuale.', 45, 0, 15, '50', '0', ['owner', 'staff', 'extra']],
                        ['Terapia manuale', 'Mobilizzazioni e trattamento dei tessuti molli.', 30, 0, 10, '40', '0', ['owner', 'staff', 'extra']],
                        ['Tecarterapia', 'Seduta di tecarterapia.', 30, 0, 10, '35', '0', ['staff', 'extra']],
                        ['Rieducazione posturale', 'Seduta individuale di rieducazione posturale globale.', 60, 0, 10, '60', '0', ['owner']],
                    ],
                    'Massaggi' => [
                        ['Massaggio decontratturante', 'Massaggio mirato per tensioni muscolari.', 45, 0, 10, '45', '22', ['staff', 'extra']],
                        ['Linfodrenaggio', 'Linfodrenaggio manuale.', 60, 0, 10, '', '22', ['staff']],
                    ],
                ],
                'customers' => [1, 2, 3, 4, 6, 7],
                'guests' => [['Giuseppe', 'Mancini', '333 100 2006'], ['Anna', 'Testa', '333 100 2007']],
            ],
        ];
    }
}
