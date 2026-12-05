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
use App\Actions\Inventory\AdjustStock;
use App\Actions\Inventory\CreateProduct;
use App\Actions\Inventory\LoadStock;
use App\Actions\Inventory\RecordSale;
use App\Actions\Inventory\ReturnSaleItem;
use App\Actions\Onboarding\PublishShop;
use App\Actions\Service\CreateService;
use App\Actions\Shop\AddShopPhotos;
use App\Actions\Shop\UpdateBookingSettings;
use App\Actions\Shop\UpdateShopImage;
use App\Actions\Staff\StaffDefaults;
use App\Actions\Staff\UpdateStaffPhoto;
use App\Domain\Booking\BookingRuleViolation;
use App\Domain\Booking\SlotNoLongerAvailable;
use App\Domain\Hours\LocalDateTime;
use App\Domain\Hours\WeeklySchedule;
use App\Domain\Media\ImageVariant;
use App\Domain\Ratings\RatingScore;
use App\Domain\Ratings\ShopRatingAggregate;
use App\Domain\Shop\BookingSettings;
use App\Domain\Tenancy\CurrentShop;
use App\Enums\AppointmentSource;
use App\Enums\AppointmentStatus;
use App\Enums\ClosureSource;
use App\Enums\ConsentType;
use App\Enums\LocationSource;
use App\Enums\RatingReportReason;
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
use App\Models\Product;
use App\Models\RatingReport;
use App\Models\Service;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopPhoto;
use App\Models\ShopRating;
use App\Models\TimeOff;
use App\Models\User;
use App\Support\ItalianHolidays;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Random\Engine\Mt19937;
use Random\Randomizer;

/**
 * Demo data for trying new features locally. NOT called by DatabaseSeeder.
 * Run: `php artisan db:seed --class=DemoSeeder` (seeds the categories when missing).
 *
 * - 2 customers without a shop (they book online at every shop);
 * - 6 shop owners, one published shop each, all in the province of Foggia around the Gargano (map search with
 *   real clusters): in San Nicandro Garganico a barber (auto-confirm), a hair salon, a nail studio and a
 *   physiotherapy practice (health category, manual approval), plus a hair salon in Apricena and a beauty
 *   centre in Cagnano Varano (manual approval, so it has pending requests). The owner works the opening hours and does
 *   every service; each shop also has a collaborator with a login, their own working hours and only some
 *   of the services (so the member filter, "anyone" and per-member availability can be tried);
 * - appointments from Monday of this week to Sunday of next week (shop-local): the past ones
 *   completed / no-show / cancelled, the future ones confirmed, pending or cancelled; customers are the
 *   two demo accounts plus two guests per shop (no account);
 * - HISTORY_WEEKS weeks of past visits before that (completed / no-show / cancelled), with extra guests who
 *   are regulars, lapsed or new, so the statistics page (/gestione/{shop}/statistiche) has something to show;
 * - the next national holiday as a closure, and next Wednesday afternoon off for each owner;
 * - inventory: a few products per shop (one of them low on stock), stock loads, sales (some linked to
 *   completed appointments and their customers, one by the collaborator), a return and a recount;
 * - ratings (RATINGS) from the two customers and five reviewer accounts (RATERS): most shops show an average,
 *   two stay "Nuovo su Avanti"; some have an owner reply, one is reported by its owner (Filament "Valutazioni");
 * - images, only when provided: files in database/seeders/demo-images/{shop slug}/ (see the README there)
 *   become the logo, cover, gallery and staff photos. Missing files are skipped; an image already set is kept.
 *
 * All logins: `*@demo.avanti.test`, password `password`. All names are invented.
 *
 * Idempotent: users and shops are created only when missing; every run deletes the demo shops'
 * appointments and books them again around "now"; products are created when missing and their stock
 * ledger and sales are rebuilt on every run. Nothing outside the demo users and shops is read or
 * changed. Appointments go through the booking actions (valid, no overlaps, history rows); appointment
 * events are faked while seeding so no e-mail is queued.
 *
 * @phpstan-type Ranges array<int, list<array{0: string, 1: string}>>
 * @phpstan-type ServiceRow array{0: string, 1: string, 2: int, 3: int, 4: string}
 * @phpstan-type ShopSpec array{
 *     slug: string, name: string, category: string, description: string,
 *     address: array{0: string, 1: string, 2: string, 3: string}, location: array{0: float, 1: float}, phone: string, accent_color: string,
 *     owner: array{0: string, 1: string, 2: string}, display_name: string,
 *     collaborator: array{user: array{0: string, 1: string, 2: string}, display_name: string, hours: Ranges, services: list<string>},
 *     booking_settings: array<string, bool|int>, opening_hours: Ranges, services: list<ServiceRow>,
 *     guests: list<array{0: string, 1: string, 2: string}>
 * }
 */
class DemoSeeder extends Seeder
{
    public const string EMAIL_DOMAIN = 'demo.avanti.test';

    public const string PASSWORD = 'password';

    /** Customers without a shop: [first name, last name, e-mail local part]. */
    public const array CUSTOMERS = [
        ['Giulia', 'Bianchi', 'giulia.bianchi'],
        ['Luca', 'Verdi', 'luca.verdi'],
    ];

    /** Customers who only leave ratings (invented): [first name, last name, e-mail local part]. */
    public const array RATERS = [
        ['Marta', 'Colombo', 'marta.colombo'],
        ['Paolo', 'Esposito', 'paolo.esposito'],
        ['Sofia', 'Greco', 'sofia.greco'],
        ['Antonio', 'Marino', 'antonio.marino'],
        ['Elisa', 'Fontana', 'elisa.fontana'],
    ];

    /**
     * Ratings per shop slug (docs/09-RATINGS.md): [author, stars, text, days ago, owner reply, reported by the owner].
     * Author 0–1 = CUSTOMERS (their last completed visit there, when the rebuilt agenda has one), 2+ = RATERS.
     * From 3 ratings a shop shows its average; below, "Nuovo su Avanti". Health shops get stars only.
     *
     * @var array<string, list<array{0: int, 1: int, 2: string|null, 3: int, 4: string|null, 5: bool}>>
     */
    public const array RATINGS = [
        'barberia-garganica' => [
            [1, 5, 'Antonio è bravissimo, il taglio dura settimane.', 1, 'Grazie Luca, alla prossima!', false],
            [2, 4, 'Atmosfera da barberia di una volta.', 9, null, false],
            [4, 5, null, 25, null, false],
            [3, 3, 'Bene il taglio, ma ho aspettato venti minuti.', 40, null, false],
        ],
        'parrucchiera-stella' => [
            [0, 5, 'Colore bellissimo, proprio quello che volevo.', 5, null, false],
            [4, 4, 'Brave e simpatiche.', 18, null, false],
        ],
        'nail-studio-aurora' => [
            [2, 5, 'Semipermanente perfetto, dura tre settimane.', 7, 'Grazie Sofia!', false],
            [3, 4, null, 14, null, false],
            [1, 5, 'Precisione incredibile.', 30, null, false],
        ],
        'fisioterapia-del-gargano' => [
            [0, 5, null, 3, null, false],
            [2, 5, null, 10, null, false],
            [4, 4, null, 22, null, false],
        ],
        'hair-lab-apricena' => [
            [1, 4, 'Taglio moderno e veloce.', 8, null, false],
        ],
        'centro-estetico-varano' => [
            [0, 5, 'Trattamento viso rilassante, personale gentilissimo.', 4, 'Grazie mille Giulia, a presto!', false],
            [2, 4, 'Brave e puntuali.', 15, null, false],
            [3, 1, 'Non ci sono mai stato, ma tanto per dire: pessimi!', 6, null, true],
        ],
    ];

    /**
     * Inventory per shop slug: [name, category, SKU, barcode, price, cost (euros), low-stock threshold,
     * stock loaded]. The last product of each shop starts low on stock (alert on the dashboard).
     *
     * @var array<string, list<array{0: string, 1: string, 2: string, 3: string, 4: string, 5: string, 6: int, 7: int}>>
     */
    public const array PRODUCTS = [
        'barberia-garganica' => [
            ['Shampoo all’olio d’oliva 250 ml', 'Capelli', 'BG-SH250', '8052345000018', '12', '5', 3, 12],
            ['Olio da barba agli agrumi 30 ml', 'Barba', 'BG-OB030', '8052345000025', '15', '6', 2, 8],
            ['Pomata lucida 100 ml', 'Styling', 'BG-PL100', '8052345000032', '13', '5,20', 3, 6],
            ['Dopobarba lenitivo 100 ml', 'Barba', 'BG-DB100', '8052345000049', '11', '4,50', 3, 3],
        ],
        'parrucchiera-stella' => [
            ['Shampoo capelli colorati 300 ml', 'Capelli', 'PS-SC300', '8052345000117', '16', '6,80', 3, 10],
            ['Maschera ristrutturante 200 ml', 'Capelli', 'PS-MR200', '8052345000124', '22', '9', 2, 6],
            ['Olio per punte 50 ml', 'Capelli', 'PS-OP050', '8052345000131', '18', '7', 2, 6],
            ['Spray termoprotettore 150 ml', 'Styling', 'PS-ST150', '8052345000148', '14', '5,50', 3, 3],
        ],
        'nail-studio-aurora' => [
            ['Olio per cuticole 15 ml', 'Mani', 'NA-OC015', '8052345000216', '9', '3,20', 3, 12],
            ['Crema mani all’argan 75 ml', 'Mani', 'NA-CM075', '8052345000223', '11', '4', 3, 10],
            ['Smalto rosso Gargano 10 ml', 'Smalti', 'NA-SR010', '8052345000230', '8', '2,80', 4, 12],
            ['Lima in vetro', 'Accessori', 'NA-LV001', '8052345000247', '7', '2,50', 3, 3],
        ],
        'fisioterapia-del-gargano' => [
            ['Fascia elastica media', 'Esercizio', 'FG-FE001', '8052345000315', '12', '5', 2, 8],
            ['Crema all’arnica 100 ml', 'Creme', 'FG-CA100', '8052345000322', '14', '6', 2, 6],
            ['Pallina per automassaggio', 'Esercizio', 'FG-PA001', '8052345000339', '8', '3', 2, 8],
            ['Cerotti per kinesio tape', 'Accessori', 'FG-KT001', '8052345000346', '15', '6,50', 3, 3],
        ],
        'hair-lab-apricena' => [
            ['Shampoo uso frequente 250 ml', 'Capelli', 'HL-SF250', '8052345000414', '11', '4,50', 3, 12],
            ['Balsamo nutriente 200 ml', 'Capelli', 'HL-BN200', '8052345000421', '13', '5', 2, 8],
            ['Cera opaca 100 ml', 'Styling', 'HL-CO100', '8052345000438', '14', '5,50', 3, 6],
            ['Lacca tenuta forte 300 ml', 'Styling', 'HL-LT300', '8052345000445', '10', '3,80', 3, 3],
        ],
        'centro-estetico-varano' => [
            ['Crema viso idratante 50 ml', 'Viso', 'CV-CV050', '8052345000513', '28', '11', 2, 6],
            ['Scrub corpo al sale 200 ml', 'Corpo', 'CV-SC200', '8052345000520', '19', '7,50', 2, 6],
            ['Crema mani 75 ml', 'Mani', 'CV-CM075', '8052345000537', '10', '3,80', 4, 10],
            ['Olio corpo rilassante 100 ml', 'Corpo', 'CV-OC100', '8052345000544', '22', '9', 2, 3],
        ],
    ];

    /** Share of free time that gets booked. */
    private const float BUSY = 0.45;

    /** Weeks of past visits before this week, for the statistics page (60+ days, so lapsed customers exist). */
    public const int HISTORY_WEEKS = 16;

    /** Share of free time booked in the past weeks (lighter, keeps the seeder fast). */
    private const float HISTORY_BUSY = 0.25;

    /** Extra guests (no account) who only appear in the past weeks: HISTORY_GUEST_COUNT names from these lists. */
    private const array HISTORY_FIRST_NAMES = [
        'Paolo', 'Francesca', 'Stefano', 'Elisa', 'Roberto', 'Valentina', 'Andrea', 'Silvia',
        'Matteo', 'Federica', 'Simone', 'Alessia', 'Lorenzo', 'Serena', 'Riccardo', 'Giorgia',
    ];

    private const array HISTORY_LAST_NAMES = [
        'Ricci', 'Marino', 'Greco', 'Conti', 'Costa', 'Fontana', 'Moretti', 'Barbieri', 'Lombardi', 'Rinaldi', 'Caruso', 'Ferri',
        'Mancini', 'Leone', 'Longo', 'Gatti', 'Testa', 'Serra', 'Fabbri', 'Villa', 'Cattaneo', 'Mariani', 'Coppola', 'Farina',
    ];

    private const int HISTORY_GUEST_COUNT = 40;

    /**
     * Visit profiles of the history guests, cycled: [weight, from week, to week) with weeks counted from the start
     * of the history (0) to this week (HISTORY_WEEKS = 16). Regulars come often over the whole period, occasional
     * ones now and then, lapsed ones stop 8+ weeks ago (60+ days), "paused" ones about a month ago, new ones start
     * in the last 3 weeks.
     */
    private const array HISTORY_PROFILES = [
        [3, 0, 16], [1, 0, 16], [1, 0, 16], [2, 0, 7], [1, 3, 16],
        [3, 0, 16], [1, 0, 16], [2, 1, 8], [2, 13, 16], [1, 4, 12],
    ];

    private Randomizer $random;

    private string $passwordHash;

    public function run(): void
    {
        $this->random = new Randomizer(new Mt19937(20261204));
        $this->passwordHash = Hash::make(self::PASSWORD);

        if (Category::query()->count() === 0) {
            $this->call(CategorySeeder::class);
        }

        $dispatcher = Event::getFacadeRoot();
        $modelDispatcher = Model::getEventDispatcher();
        Event::fake([AppointmentBooked::class, AppointmentCancelled::class, AppointmentRescheduled::class, AppointmentStatusChanged::class]);

        $shops = [];

        try {
            $customers = array_map(fn (array $person): User => $this->user(...$person), self::CUSTOMERS);
            $raters = array_map(fn (array $person): User => $this->user(...$person), self::RATERS);

            foreach (self::shops() as $spec) {
                $shop = $this->seedShop($spec, $customers, $raters);

                if ($shop !== null) {
                    $shops[] = $shop;
                }
            }
        } finally {
            Event::swap($dispatcher);

            if ($modelDispatcher !== null) {
                Model::setEventDispatcher($modelDispatcher);
            }
        }

        $this->printSummary($customers, $shops);
    }

    /**
     * @param  ShopSpec  $spec
     * @param  list<User>  $customers
     * @param  list<User>  $raters
     */
    private function seedShop(array $spec, array $customers, array $raters): ?Shop
    {
        $shop = Shop::query()->withTrashed()->where('slug', $spec['slug'])->first();

        if ($shop !== null && ! $this->isDemoShop($shop)) {
            $this->command?->warn("Skipping {$spec['slug']}: the slug belongs to a shop that is not demo data.");

            return null;
        }

        if ($shop?->trashed()) {
            $this->command?->warn("Skipping {$spec['slug']}: the demo shop was deleted.");

            return null;
        }

        $shop ??= $this->createShop($spec);
        $this->ensureLocation($shop, $spec);

        app(CurrentShop::class)->runAs($shop, function () use ($shop, $spec, $customers, $raters): void {
            $this->ensureCollaborator($shop, $spec);
            $this->ensureImages($shop);
            $this->ensureNextHolidayClosure($shop);
            $this->ensureTimeOffNextWeek($shop);
            $this->rebuildAppointments($shop, $spec, $customers);
            $this->rebuildInventory($shop, $spec);
            $this->rebuildRatings($shop, [...$customers, ...$raters]);
        });

        return $shop;
    }

    /**
     * Demo shops created before maps existed get their pin too (re-runnable seeder).
     *
     * @param  ShopSpec  $spec
     */
    private function ensureLocation(Shop $shop, array $spec): void
    {
        if ($shop->getAttribute('latitude') !== null) {
            return;
        }

        $shop->forceFill([
            'latitude' => $spec['location'][0],
            'longitude' => $spec['location'][1],
            'location_source' => LocationSource::Geocoded,
        ])->saveQuietly();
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
        $ownerUser = $this->user(...$spec['owner']);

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
                // Real coordinates, so the seeder never calls the geocoder (no network needed).
                'latitude' => $spec['location'][0],
                'longitude' => $spec['location'][1],
                'phone' => $spec['phone'],
                'email' => $ownerUser->email,
                'timezone' => 'Europe/Rome',
                'accent_color' => $spec['accent_color'],
                'booking_settings' => BookingSettings::defaults(),
            ]);
            $shop->forceFill(['status' => ShopStatus::Draft, 'is_published' => false, 'location_source' => LocationSource::Geocoded])->save();

            return app(CurrentShop::class)->runAs($shop, function () use ($shop, $spec, $ownerUser): Shop {
                app(UpdateBookingSettings::class)->handle($shop, $spec['booking_settings']);
                app(SaveOpeningHours::class)->handle($shop, WeeklySchedule::fromArray(self::schedule($spec['opening_hours'])));

                // The owner is the only member and works the opening hours (no working-hour rows).
                $owner = new ShopMember([
                    'display_name' => $spec['display_name'],
                    'permissions' => [],
                    'calendar_color' => StaffDefaults::nextCalendarColor($shop),
                    'is_bookable' => true,
                    'is_active' => true,
                    'sort_order' => StaffDefaults::nextSortOrder($shop),
                ]);
                $owner->forceFill([
                    'shop_id' => $shop->id,
                    'user_id' => $ownerUser->id,
                    'role' => ShopRole::Owner,
                    'invitation_accepted_at' => CarbonImmutable::now(),
                ])->save();

                foreach ($spec['services'] as [$name, $description, $duration, $after, $price]) {
                    app(CreateService::class)->handle($shop, [
                        'name' => $name,
                        'description' => $description,
                        'duration_minutes' => $duration,
                        'buffer_before_minutes' => 0,
                        'buffer_after_minutes' => $after,
                        'price' => $price,
                        'vat_rate' => '22',
                        'is_active' => true,
                        'staff' => [$owner->id],
                    ]);
                }

                app(PublishShop::class)->handle($ownerUser, $shop);

                return $shop->refresh();
            });
        });
    }

    /**
     * The shop's collaborator: a staff member with a login, their own working hours and some of the
     * services. Created once (also for demo shops seeded before collaborators existed); services listed
     * in the spec are (re)attached if missing. Idempotent.
     *
     * @param  ShopSpec  $spec
     */
    private function ensureCollaborator(Shop $shop, array $spec): void
    {
        $collaborator = $spec['collaborator'];
        $user = $this->user(...$collaborator['user']);
        $member = ShopMember::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->where('user_id', $user->id)->first();

        if ($member === null) {
            $member = new ShopMember([
                'display_name' => $collaborator['display_name'],
                'permissions' => StaffPermission::defaults(),
                'calendar_color' => StaffDefaults::nextCalendarColor($shop),
                'is_bookable' => true,
                'is_active' => true,
                'sort_order' => StaffDefaults::nextSortOrder($shop),
            ]);
            $member->forceFill([
                'shop_id' => $shop->id,
                'user_id' => $user->id,
                'role' => ShopRole::Staff,
                'invitation_accepted_at' => CarbonImmutable::now(),
            ])->save();

            app(SaveWorkingHours::class)->handle($member, WeeklySchedule::fromArray(self::schedule($collaborator['hours'])));
        }

        foreach ($shop->services()->whereIn('name', $collaborator['services'])->get() as $service) {
            if (! $service->staff()->whereKey($member->id)->exists()) {
                $service->staff()->attach($member->id, ['shop_id' => $shop->id]);
            }
        }
    }

    /**
     * Optional demo images from database/seeders/demo-images/{slug}/: `logo.*`, `cover.*`, `gallery-*.*`
     * (sorted by name, up to the gallery limit), `staff-owner.*`, `staff-collaborator.*` (jpg, jpeg, png, webp).
     * Stored through the same actions as the uploads (resized WebP). Only what is still empty is filled.
     */
    private function ensureImages(Shop $shop): void
    {
        $dir = self::imagesDirectory().'/'.$shop->slug;

        if (! is_dir($dir)) {
            return;
        }

        foreach (['logo' => ImageVariant::Logo, 'cover' => ImageVariant::Cover] as $name => $variant) {
            $file = self::imageFile($dir, $name);

            if ($file !== null && $shop->getAttribute($name.'_path') === null) {
                app(UpdateShopImage::class)->handle($shop, $variant, $file);
            }
        }

        $gallery = glob($dir.'/gallery-*.{jpg,jpeg,png,webp}', GLOB_BRACE) ?: [];
        sort($gallery);

        if ($gallery !== [] && ! $shop->photos()->exists()) {
            $files = array_map(fn (string $path): UploadedFile => new UploadedFile($path, basename($path), null, null, true), array_slice($gallery, 0, ShopPhoto::MAX_PER_SHOP));
            app(AddShopPhotos::class)->handle($shop, $files);
        }

        $members = [
            'staff-owner' => $shop->owners()->first(),
            'staff-collaborator' => $shop->members()->where('role', ShopRole::Staff->value)->whereNotNull('user_id')->first(),
        ];

        foreach ($members as $name => $member) {
            $file = self::imageFile($dir, $name);

            if ($file !== null && $member !== null && $member->getAttribute('photo_path') === null) {
                app(UpdateStaffPhoto::class)->handle($member, $file);
            }
        }
    }

    /** Tests point this at a temporary folder. */
    public static ?string $imagesPath = null;

    public static function imagesDirectory(): string
    {
        return self::$imagesPath ?? database_path('seeders/demo-images');
    }

    private static function imageFile(string $dir, string $name): ?UploadedFile
    {
        foreach (['jpg', 'jpeg', 'png', 'webp'] as $extension) {
            $path = "{$dir}/{$name}.{$extension}";

            if (is_file($path)) {
                return new UploadedFile($path, basename($path), null, null, true);
            }
        }

        return null;
    }

    /** The next national holiday (from today, shop-local) as an accepted holiday closure. Idempotent. */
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

    /** The owner takes next Wednesday afternoon off (14:00–17:00 local), so time off shows in the calendar. Idempotent. */
    private function ensureTimeOffNextWeek(Shop $shop): void
    {
        $owner = $shop->owners()->firstOrFail();
        $day = CarbonImmutable::now($shop->timezone)->startOfWeek()->addWeek()->addDays(2)->format('Y-m-d');
        $from = LocalDateTime::toUtc($day, '14:00', $shop->timezone);
        $to = LocalDateTime::toUtc($day, '17:00', $shop->timezone);

        $exists = TimeOff::query()->where('shop_member_id', $owner->id)
            ->where('starts_at', '<', $to)->where('ends_at', '>', $from)->exists();

        if (! $exists) {
            app(CreateTimeOff::class)->handle($owner, $day, '14:00', $day, '17:00', __('demo.time_off_reason'));
        }
    }

    /**
     * Deletes the shop's appointments (and their history), then books HISTORY_WEEKS weeks of past visits
     * (for the statistics page) and Monday of this week → Sunday of next week (shop-local).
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
        $members = $shop->members()->with('user')->where('is_active', true)->where('is_bookable', true)->orderBy('sort_order')->get();
        $services = $shop->services()->where('is_active', true)->with('staff')->get();
        $closed = $shop->closures()->get()->flatMap(fn ($closure) => self::dateRange($closure->starts_on, $closure->ends_on))->all();
        $now = CarbonImmutable::now();
        $monday = $now->setTimezone($shop->timezone)->startOfWeek();
        $day = fn (CarbonImmutable $date, float $busy, Closure $pick) => $this->fillDay($shop, $spec, $date, $members, $services, $busy, $pick, $owner, $now);

        $this->bookHistory($shop, $spec, $monday, $customers, $day);

        // Demo accounts keep room to book online themselves: at most (limit − 2) upcoming bookings each
        // (desk bookings ignore the limit, so without this the seeder would push them over it).
        $cap = max(0, $shop->booking_settings->maxFutureBookingsPerCustomer - 2);
        $guests = array_values(array_filter($customers, fn (Customer $customer): bool => $customer->user_id === null));
        $upcoming = [];
        $pick = function (CarbonImmutable $startsAt) use ($customers, $guests, $cap, $now, &$upcoming): Customer {
            $customer = $customers[$this->random->getInt(0, count($customers) - 1)];

            if ($startsAt->greaterThan($now) && $customer->user_id !== null && $guests !== []) {
                if (($upcoming[$customer->id] ?? 0) >= $cap) {
                    return $guests[$this->random->getInt(0, count($guests) - 1)];
                }

                $upcoming[$customer->id] = ($upcoming[$customer->id] ?? 0) + 1;
            }

            return $customer;
        };

        for ($offset = 0; $offset < 14; $offset++) {
            $date = $monday->addDays($offset);

            if (! in_array($date->format('Y-m-d'), $closed, true)) {
                $day($date, self::BUSY, $pick);
            }
        }
    }

    /**
     * Past visits for the statistics page: HISTORY_WEEKS weeks before this week (national holidays skipped),
     * less busy than the current weeks. Customers follow a profile (HISTORY_PROFILES) so the page has regulars,
     * lapsed customers (not seen for 60+ days) and new ones; the demo accounts and the shop's two guests
     * come now and then over the whole period.
     *
     * @param  ShopSpec  $spec
     * @param  list<Customer>  $customers
     * @param  Closure(CarbonImmutable, float, Closure(CarbonImmutable): Customer): void  $day
     */
    private function bookHistory(Shop $shop, array $spec, CarbonImmutable $monday, array $customers, Closure $day): void
    {
        $start = $monday->subWeeks(self::HISTORY_WEEKS);
        $holidays = [];
        foreach (array_unique([$start->year, $monday->year]) as $year) {
            foreach (ItalianHolidays::forYear($year) as $holiday) {
                $holidays[] = $holiday['date']->format('Y-m-d');
            }
        }

        $pool = array_map(fn (Customer $customer): array => ['customer' => $customer, 'weight' => 2, 'from' => 0, 'to' => self::HISTORY_WEEKS], $customers);

        foreach ($this->historyGuestsFor($shop) as [$customer, [$weight, $from, $to]]) {
            $pool[] = ['customer' => $customer, 'weight' => $weight, 'from' => $from, 'to' => $to];
        }

        for ($date = $start; $date->lessThan($monday); $date = $date->addDay()) {
            if (in_array($date->format('Y-m-d'), $holidays, true)) {
                continue;
            }

            $week = intdiv((int) $start->diffInDays($date), 7);
            $active = array_values(array_filter($pool, fn (array $entry): bool => $week >= $entry['from'] && $week < $entry['to']));
            $total = array_sum(array_column($active, 'weight'));

            $day($date, self::HISTORY_BUSY, function () use ($active, $total): Customer {
                $roll = $this->random->getInt(1, $total);

                foreach ($active as $entry) {
                    $roll -= $entry['weight'];

                    if ($roll <= 0) {
                        return $entry['customer'];
                    }
                }

                return $active[0]['customer'];
            });
        }
    }

    /**
     * Books one local day for every member: walks their working ranges and, with probability $busy, books a
     * random service they perform for the customer chosen by $pick (given the start), else skips 15–30 min.
     *
     * @param  ShopSpec  $spec
     * @param  Collection<int, ShopMember>  $members
     * @param  Collection<int, Service>  $services
     * @param  Closure(CarbonImmutable): Customer  $pick
     */
    private function fillDay(Shop $shop, array $spec, CarbonImmutable $date, Collection $members, Collection $services, float $busy, Closure $pick, User $owner, CarbonImmutable $now): void
    {
        $collaboratorEmail = $spec['collaborator']['user'][2].'@'.self::EMAIL_DOMAIN;

        foreach ($members as $member) {
            $isCollaborator = $member->user?->email === $collaboratorEmail;
            $ranges = ($isCollaborator ? $spec['collaborator']['hours'] : $spec['opening_hours'])[$date->dayOfWeekIso] ?? [];
            $memberServices = $services->filter(fn (Service $service): bool => $service->staff->contains('id', $member->id))->values();

            if ($memberServices->isEmpty()) {
                continue;
            }

            foreach ($ranges as [$from, $to]) {
                $cursor = LocalDateTime::toUtc($date->format('Y-m-d'), $from, $shop->timezone);
                $end = LocalDateTime::toUtc($date->format('Y-m-d'), $to, $shop->timezone);

                while ($cursor->lessThan($end)) {
                    /** @var Service $service */
                    $service = $memberServices[$this->random->getInt(0, $memberServices->count() - 1)];
                    $blockedEnd = $cursor->addMinutes($service->duration_minutes + $service->buffer_after_minutes);

                    if ($blockedEnd->greaterThan($end)) {
                        break;
                    }

                    if ($this->random->nextFloat() < $busy) {
                        $this->book($shop, $service, $member, $pick($cursor), $cursor, $owner, $now);
                        $cursor = self::roundUpToQuarter($blockedEnd);
                    } else {
                        $cursor = $cursor->addMinutes($this->random->getInt(1, 2) * 15);
                    }
                }
            }
        }
    }

    /**
     * Demo ratings (RATINGS), rebuilt on every run: the shop's ratings and reports are deleted and written
     * again, then the aggregate is recalculated. Written directly (not through SubmitRating): the rebuilt
     * agenda changes on every run, so the reviewers' visits are dated "N days ago" (the demo customers'
     * ratings refer to their last completed visit when there is one).
     *
     * @param  list<User>  $authors  CUSTOMERS then RATERS
     */
    private function rebuildRatings(Shop $shop, array $authors): void
    {
        $specs = self::RATINGS[$shop->slug] ?? [];
        $health = (bool) $shop->category()->value('is_health');
        $owner = $shop->owners()->with('user')->firstOrFail()->user;
        $now = CarbonImmutable::now();

        DB::transaction(function () use ($shop, $specs, $health, $owner, $authors, $now): void {
            ShopRatingAggregate::lock($shop->id);
            ShopRating::query()->where('shop_id', $shop->id)->delete(); // reports cascade

            foreach ($specs as [$author, $stars, $body, $daysAgo, $reply, $reported]) {
                $user = $authors[$author];
                $customer = app(ResolveCustomerForUser::class)->handle($shop, $user);
                $visit = Appointment::query()->where('shop_id', $shop->id)->where('customer_id', $customer->id)
                    ->where('status', AppointmentStatus::Completed->value)->latest('starts_at')->first();
                $createdAt = $now->subDays($daysAgo)->setTime(19, 30);

                $rating = (new ShopRating)->forceFill([
                    'shop_id' => $shop->id,
                    'user_id' => $user->id,
                    'customer_id' => $customer->id,
                    'appointment_id' => $visit?->id,
                    'visited_at' => $visit !== null ? $visit->starts_at : $createdAt->subDay()->setTime(9, 0)->utc(),
                    'stars' => $stars,
                    'body' => $health ? null : $body,
                    'reply_body' => $health ? null : $reply,
                    'reply_by_user_id' => $health || $reply === null ? null : $owner->id,
                    'replied_at' => $health || $reply === null ? null : $createdAt->addDay()->utc(),
                    'created_at' => $createdAt->utc(),
                    'updated_at' => $createdAt->utc(),
                ]);
                $rating->save();

                if ($reported) {
                    (new RatingReport)->forceFill([
                        'shop_rating_id' => $rating->id,
                        'reporter_user_id' => $owner->id,
                        'reason' => RatingReportReason::Fake,
                        'note' => 'Questo cliente non risulta tra le nostre visite.',
                    ])->save();
                }
            }

            ShopRatingAggregate::recalculate($shop->id);
        });

        Cache::forget(RatingScore::CACHE_KEY);
    }

    /**
     * Products (created when missing, matched by SKU) with their whole stock history rebuilt: the demo
     * shop's sales and stock movements are wiped (raw deletes: the ledger is append-only for the app) and
     * written again through the inventory actions, so stock = ledger.
     *
     * @param  ShopSpec  $spec
     */
    private function rebuildInventory(Shop $shop, array $spec): void
    {
        $products = self::PRODUCTS[$spec['slug']] ?? [];

        if ($products === []) {
            return;
        }

        DB::transaction(function () use ($shop): void {
            DB::table('stock_movements')->where('shop_id', $shop->id)->delete();
            DB::table('sales')->where('shop_id', $shop->id)->delete(); // sale_items cascade
            DB::table('products')->where('shop_id', $shop->id)->update(['stock_quantity' => 0]);
        });

        $ownerMember = $shop->owners()->with('user')->firstOrFail();
        $owner = $ownerMember->user;
        $collaborator = $shop->members()->where('role', ShopRole::Staff->value)->whereNotNull('user_id')->with('user')->first();

        /** @var list<Product> $created */
        $created = [];
        foreach ($products as [$name, $category, $sku, $barcode, $price, $cost, $threshold, $stock]) {
            $product = $shop->products()->where('sku', $sku)->first()
                ?? app(CreateProduct::class)->handle($shop, [
                    'name' => $name, 'category' => $category, 'sku' => $sku, 'barcode' => $barcode,
                    'price' => $price, 'cost' => $cost, 'low_stock_threshold' => $threshold,
                ], $owner);

            app(LoadStock::class)->handle($product, ['quantity' => $stock, 'note' => 'Ordine fornitore'], $owner);
            $created[] = $product;
        }

        // Sales after the completed appointments of this week, for the appointment's customer.
        $completed = Appointment::query()->withoutGlobalScopes()
            ->where('shop_id', $shop->id)
            ->where('status', AppointmentStatus::Completed->value)
            ->orderBy('starts_at')
            ->limit(4)
            ->get();
        $payments = ['card', 'cash', 'cash', 'card'];

        foreach ($completed as $i => $appointment) {
            $product = $created[$i % count($created)];
            app(RecordSale::class)->handle($ownerMember, [
                'lines' => [['product' => $product->ulid, 'quantity' => 1 + ($i % 2)]],
                'appointment' => $appointment->ulid,
                'payment_method' => $payments[$i],
            ], $owner);
        }

        // A walk-in sale by the collaborator, without a customer.
        if ($collaborator !== null) {
            app(RecordSale::class)->handle($collaborator, [
                'lines' => [['product' => $created[0]->ulid, 'quantity' => 1], ['product' => $created[1]->ulid, 'quantity' => 1]],
                'payment_method' => 'cash',
            ], $collaborator->user);
        }

        // One unit returned from the first sale, and a recount of the last product.
        $firstItem = $shop->sales()->orderBy('id')->first()?->items()->first();
        if ($firstItem !== null) {
            app(ReturnSaleItem::class)->handle($firstItem, ['quantity' => 1, 'note' => 'Confezione danneggiata'], $owner);
        }

        $last = end($created)->fresh();
        if ($last !== null && $last->stock_quantity > 0) {
            app(AdjustStock::class)->handle($last, ['counted' => $last->stock_quantity - 1, 'note' => 'Inventario: un pezzo rotto'], $owner);
        }
    }

    private function book(Shop $shop, Service $service, ShopMember $member, Customer $customer, CarbonImmutable $startsAt, User $owner, CarbonImmutable $now): void
    {
        $create = app(CreateAppointment::class);

        try {
            if ($startsAt->lessThan($now)) {
                // The engine refuses past times unless overridden (overlaps are still checked).
                $appointment = $create->handle($service, $customer, $startsAt, $member, AppointmentSource::Manual, $owner, overrideAvailability: true);
                $this->settlePast($appointment, $owner, $now);

                return;
            }

            $customerUser = $customer->user_id === null ? null : User::query()->find($customer->user_id);
            $appointment = null;

            if ($customerUser !== null) {
                try {
                    $appointment = $create->handle($service, $customer, $startsAt, $member, AppointmentSource::Online, $customerUser, $this->customerNote());
                } catch (SlotNoLongerAvailable|BookingRuleViolation) {
                    $appointment = null; // e.g. the max-future-bookings limit or the lead time: booked from the desk.
                }
            }

            $appointment ??= $create->handle($service, $customer, $startsAt, $member, AppointmentSource::Manual, $owner);
            $this->settleFuture($shop, $appointment, $owner, $customerUser, $now);
        } catch (SlotNoLongerAvailable|BookingRuleViolation) {
            // Closure or an overlap: leave the time free.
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

        // Manual approval: the shop has already confirmed about half of the online requests.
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
     * The demo customers' profiles in this shop (created on demand, like a first booking) plus the
     * shop's guests (no account, created by the shop).
     *
     * @param  ShopSpec  $spec
     * @param  list<User>  $customerUsers
     * @return list<Customer>
     */
    private function customersFor(Shop $shop, array $spec, array $customerUsers): array
    {
        $customers = array_map(fn (User $user): Customer => app(ResolveCustomerForUser::class)->handle($shop, $user), $customerUsers);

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
     * The history-only guests in this shop with their visit profile (created on demand, found by name afterwards).
     * Guest i = HISTORY_FIRST_NAMES[i mod 16] + HISTORY_LAST_NAMES[5i mod 24]: unique pairs for up to 48 guests.
     *
     * @return list<array{0: Customer, 1: array{0: int, 1: int, 2: int}}>
     */
    private function historyGuestsFor(Shop $shop): array
    {
        $existing = Customer::query()->where('shop_id', $shop->id)->whereNull('user_id')->get()
            ->keyBy(fn (Customer $customer): string => $customer->first_name.'|'.$customer->last_name);
        $guests = [];

        for ($i = 0; $i < self::HISTORY_GUEST_COUNT; $i++) {
            $firstName = self::HISTORY_FIRST_NAMES[$i % count(self::HISTORY_FIRST_NAMES)];
            $lastName = self::HISTORY_LAST_NAMES[($i * 5) % count(self::HISTORY_LAST_NAMES)];

            $guests[] = [$existing->get($firstName.'|'.$lastName) ?? app(CreateGuestCustomer::class)->handle($shop, [
                'first_name' => $firstName,
                'last_name' => $lastName,
                'phone' => '333 100 '.(2101 + $i),
            ]), self::HISTORY_PROFILES[$i % count(self::HISTORY_PROFILES)]];
        }

        return $guests;
    }

    /** A verified demo account (created once, never modified afterwards), with the registration consents. */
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
     * @param  Ranges  $days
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
        $rest = (int) $at->format('i') % 15;

        return $rest === 0 ? $at->setSecond(0) : $at->addMinutes(15 - $rest)->setSecond(0);
    }

    /**
     * @param  list<User>  $customers
     * @param  list<Shop>  $shops
     */
    private function printSummary(array $customers, array $shops): void
    {
        if ($this->command === null) {
            return;
        }

        $this->command->newLine();
        $this->command->info('Avanti demo data ready. Password for every demo login: '.self::PASSWORD);
        $this->command->table(
            ['Shop', 'Owner login', 'Collaborator login', 'Appointments', 'Public page', 'Dashboard'],
            array_map(fn (Shop $shop): array => [
                $shop->name,
                (string) $shop->owners()->with('user')->first()?->user?->email,
                (string) $shop->members()->where('role', ShopRole::Staff->value)->whereNotNull('user_id')->with('user')->first()?->user?->email,
                (string) Appointment::query()->withoutGlobalScopes()->where('shop_id', $shop->id)->count(),
                url('/s/'.$shop->slug),
                url('/gestione/'.$shop->slug),
            ], $shops),
        );
        $this->command->line('Customers without a shop: '.implode(', ', array_map(fn (User $user): string => $user->email, $customers)));
        $this->command->line('Their appointments: '.url('/account/appuntamenti'));
        $this->command->line('Reviewers (ratings only): '.implode(', ', array_map(fn (array $person): string => $person[2].'@'.self::EMAIL_DOMAIN, self::RATERS)));
    }

    /**
     * Services: [name, description, duration, buffer after, price in euros]. Hours: ISO day => [[from, to], …].
     *
     * @return list<ShopSpec>
     */
    public static function shops(): array
    {
        return [
            [
                'slug' => 'barberia-garganica',
                'name' => 'Barberia Garganica',
                'category' => 'barbiere',
                'description' => 'Barberia nel centro di San Nicandro Garganico: tagli classici e sfumature, barba con panno caldo e prodotti naturali del Gargano.',
                'address' => ['Corso Garibaldi 45', '71015', 'San Nicandro Garganico', 'FG'],
                'location' => [41.8381, 15.5652],
                'phone' => '+390882000301',
                'accent_color' => '#2F4B3A',
                'owner' => ['Antonio', 'Lombardi', 'antonio.lombardi'],
                'display_name' => 'Antonio',
                'collaborator' => [
                    'user' => ['Michele', 'De Santis', 'michele.desantis'],
                    'display_name' => 'Michele',
                    'hours' => [
                        2 => [['16:00', '20:00']],
                        3 => [['16:00', '20:00']],
                        4 => [['16:00', '20:00']],
                        5 => [['16:00', '20:00']],
                        6 => [['09:00', '13:00'], ['15:30', '20:00']],
                    ],
                    'services' => ['Taglio uomo', 'Sfumatura', 'Regolazione barba'],
                ],
                'booking_settings' => ['auto_confirm' => true, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 45, 'cancellation_notice_hours' => 12, 'min_lead_time_minutes' => 60, 'max_future_bookings_per_customer' => 5],
                'opening_hours' => [
                    2 => [['09:00', '13:00'], ['16:00', '20:00']],
                    3 => [['09:00', '13:00'], ['16:00', '20:00']],
                    4 => [['09:00', '13:00'], ['16:00', '20:00']],
                    5 => [['09:00', '13:00'], ['16:00', '20:00']],
                    6 => [['09:00', '13:00'], ['15:30', '20:00']],
                ],
                'services' => [
                    ['Taglio uomo', 'Taglio con forbici e macchinetta, lavaggio e styling.', 30, 0, '15'],
                    ['Sfumatura', 'Sfumatura alta o bassa con rifinitura a rasoio.', 30, 0, '13'],
                    ['Taglio e barba', 'Taglio uomo e regolazione barba.', 45, 0, '22'],
                    ['Regolazione barba', 'Rifinitura e contorni con rasoio.', 20, 0, '8'],
                ],
                'guests' => [['Vincenzo', 'Pizzarelli', '333 200 3001'], ['Leonardo', 'Augelli', '333 200 3002']],
            ],
            [
                'slug' => 'parrucchiera-stella',
                'name' => 'Parrucchiera Stella',
                'category' => 'parrucchiere',
                'description' => 'Salone per donna a San Nicandro Garganico: piega, colore, schiariture e trattamenti per capelli, su appuntamento.',
                'address' => ['Via Giacomo Matteotti 12', '71015', 'San Nicandro Garganico', 'FG'],
                'location' => [41.8372, 15.5679],
                'phone' => '+390882000302',
                'accent_color' => '#8E3B5C',
                'owner' => ['Stella', 'Ciavarella', 'stella.ciavarella'],
                'display_name' => 'Stella',
                'collaborator' => [
                    'user' => ['Anna', 'Giuliani', 'anna.giuliani'],
                    'display_name' => 'Anna',
                    'hours' => [
                        2 => [['09:00', '13:00'], ['16:00', '20:00']],
                        3 => [['09:00', '13:00'], ['16:00', '20:00']],
                        5 => [['09:00', '13:00'], ['16:00', '20:00']],
                        6 => [['09:00', '13:00']],
                    ],
                    'services' => ['Piega', 'Taglio donna'],
                ],
                'booking_settings' => ['auto_confirm' => true, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 45, 'cancellation_notice_hours' => 12, 'min_lead_time_minutes' => 60, 'max_future_bookings_per_customer' => 5],
                'opening_hours' => [
                    2 => [['09:00', '13:00'], ['16:00', '20:00']],
                    3 => [['09:00', '13:00'], ['16:00', '20:00']],
                    4 => [['09:00', '13:00'], ['16:00', '20:00']],
                    5 => [['09:00', '13:00'], ['16:00', '20:00']],
                    6 => [['09:00', '13:00'], ['15:30', '20:00']],
                ],
                'services' => [
                    ['Piega', 'Lavaggio e piega con spazzola.', 40, 5, '15'],
                    ['Taglio donna', 'Consulenza, taglio, lavaggio e piega.', 60, 5, '30'],
                    ['Colore', 'Colore completo con piega.', 90, 10, '45'],
                    ['Schiariture', 'Schiariture o balayage con tonalizzante e piega.', 150, 10, '85'],
                ],
                'guests' => [['Rosa', 'Tozzi', '333 200 3003'], ['Grazia', 'Di Viesti', '333 200 3004']],
            ],
            [
                'slug' => 'nail-studio-aurora',
                'name' => 'Nail Studio Aurora',
                'category' => 'unghie',
                'description' => 'Manicure, pedicure e ricostruzione unghie in gel a San Nicandro Garganico. Tante nail art da scegliere in studio.',
                'address' => ['Via Roma 88', '71015', 'San Nicandro Garganico', 'FG'],
                'location' => [41.8395, 15.5641],
                'phone' => '+390882000303',
                'accent_color' => '#B24C7C',
                'owner' => ['Aurora', 'Mastromatteo', 'aurora.mastromatteo'],
                'display_name' => 'Aurora',
                'collaborator' => [
                    'user' => ['Ilaria', 'Fania', 'ilaria.fania'],
                    'display_name' => 'Ilaria',
                    'hours' => [
                        3 => [['16:00', '20:00']],
                        4 => [['16:00', '20:00']],
                        5 => [['16:00', '20:00']],
                        6 => [['09:00', '13:00'], ['15:30', '20:00']],
                    ],
                    'services' => ['Semipermanente mani', 'Manicure'],
                ],
                'booking_settings' => ['auto_confirm' => true, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 45, 'cancellation_notice_hours' => 12, 'min_lead_time_minutes' => 60, 'max_future_bookings_per_customer' => 5],
                'opening_hours' => [
                    2 => [['09:00', '13:00'], ['16:00', '20:00']],
                    3 => [['09:00', '13:00'], ['16:00', '20:00']],
                    4 => [['09:00', '13:00'], ['16:00', '20:00']],
                    5 => [['09:00', '13:00'], ['16:00', '20:00']],
                    6 => [['09:00', '13:00'], ['15:30', '20:00']],
                ],
                'services' => [
                    ['Manicure', 'Limatura, cuticole e smalto classico.', 30, 5, '15'],
                    ['Semipermanente mani', 'Smalto semipermanente con preparazione dell’unghia.', 45, 5, '25'],
                    ['Ricostruzione in gel', 'Ricostruzione completa con allungamento.', 90, 10, '50'],
                    ['Pedicure estetico', 'Pedicure con trattamento della pelle e smalto.', 50, 10, '30'],
                ],
                'guests' => [['Carmela', 'Basso', '333 200 3005'], ['Francesca', 'Pazienza', '333 200 3006']],
            ],
            [
                'slug' => 'fisioterapia-del-gargano',
                'name' => 'Studio di Fisioterapia del Gargano',
                'category' => 'fisioterapista',
                'description' => 'Fisioterapia, riabilitazione e massoterapia a San Nicandro Garganico. Le richieste di appuntamento vengono confermate dallo studio.',
                'address' => ['Via Vittorio Veneto 21', '71015', 'San Nicandro Garganico', 'FG'],
                'location' => [41.836, 15.569],
                'phone' => '+390882000304',
                'accent_color' => '#1F5E7A',
                'owner' => ['Nicola', 'Damiani', 'nicola.damiani'],
                'display_name' => 'Dott. Damiani',
                'collaborator' => [
                    'user' => ['Teresa', 'Lauriola', 'teresa.lauriola'],
                    'display_name' => 'Dott.ssa Lauriola',
                    'hours' => [
                        1 => [['15:00', '19:30']],
                        3 => [['08:30', '13:00'], ['15:00', '19:30']],
                        5 => [['08:30', '13:00'], ['15:00', '19:30']],
                    ],
                    'services' => ['Seduta di fisioterapia', 'Massoterapia'],
                ],
                'booking_settings' => ['auto_confirm' => false, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 60, 'cancellation_notice_hours' => 24, 'min_lead_time_minutes' => 120, 'max_future_bookings_per_customer' => 5],
                'opening_hours' => [
                    1 => [['15:00', '19:30']],
                    2 => [['08:30', '13:00'], ['15:00', '19:30']],
                    3 => [['08:30', '13:00'], ['15:00', '19:30']],
                    4 => [['08:30', '13:00'], ['15:00', '19:30']],
                    5 => [['08:30', '13:00'], ['15:00', '19:30']],
                ],
                'services' => [
                    ['Prima visita fisioterapica', 'Valutazione e piano di trattamento.', 45, 15, '50'],
                    ['Seduta di fisioterapia', 'Seduta di terapia manuale ed esercizio terapeutico.', 45, 15, '40'],
                    ['Massoterapia', 'Massaggio decontratturante.', 30, 10, '30'],
                    ['Tecarterapia', 'Seduta di tecarterapia.', 30, 10, '35'],
                ],
                'guests' => [['Pasquale', 'Cera', '333 200 3007'], ['Raffaella', 'Gravina', '333 200 3008']],
            ],
            [
                'slug' => 'hair-lab-apricena',
                'name' => 'Hair Lab Apricena',
                'category' => 'parrucchiere',
                'description' => 'Parrucchiere uomo e donna ad Apricena: tagli moderni, colore e trattamenti, a pochi minuti da San Nicandro.',
                'address' => ['Corso Generale Torelli 30', '71011', 'Apricena', 'FG'],
                'location' => [41.7848, 15.443],
                'phone' => '+390882000305',
                'accent_color' => '#3D3A8C',
                'owner' => ['Giuseppe', 'Petrucci', 'giuseppe.petrucci'],
                'display_name' => 'Giuseppe',
                'collaborator' => [
                    'user' => ['Martina', 'Zuccarino', 'martina.zuccarino'],
                    'display_name' => 'Martina',
                    'hours' => [
                        2 => [['09:00', '13:00'], ['16:00', '20:00']],
                        3 => [['09:00', '13:00'], ['16:00', '20:00']],
                        4 => [['09:00', '13:00']],
                        6 => [['09:00', '13:00'], ['15:30', '20:00']],
                    ],
                    'services' => ['Piega', 'Taglio donna'],
                ],
                'booking_settings' => ['auto_confirm' => true, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 45, 'cancellation_notice_hours' => 12, 'min_lead_time_minutes' => 60, 'max_future_bookings_per_customer' => 5],
                'opening_hours' => [
                    2 => [['09:00', '13:00'], ['16:00', '20:00']],
                    3 => [['09:00', '13:00'], ['16:00', '20:00']],
                    4 => [['09:00', '13:00'], ['16:00', '20:00']],
                    5 => [['09:00', '13:00'], ['16:00', '20:00']],
                    6 => [['09:00', '13:00'], ['15:30', '20:00']],
                ],
                'services' => [
                    ['Taglio uomo', 'Taglio, lavaggio e styling.', 30, 0, '15'],
                    ['Taglio donna', 'Taglio, lavaggio e piega.', 60, 5, '30'],
                    ['Piega', 'Lavaggio e piega.', 40, 5, '15'],
                    ['Colore', 'Colore completo con piega.', 90, 10, '45'],
                ],
                'guests' => [['Domenico', 'Sereno', '333 200 3009'], ['Angela', 'Fiore', '333 200 3010']],
            ],
            [
                'slug' => 'centro-estetico-varano',
                'name' => 'Centro Estetico Varano',
                'category' => 'centro-estetico',
                'description' => 'Trattamenti viso e corpo, epilazione e massaggi a Cagnano Varano, sul lago. Le richieste vengono confermate dal centro.',
                'address' => ['Via Giuseppe Garibaldi 15', '71010', 'Cagnano Varano', 'FG'],
                'location' => [41.829, 15.772],
                'phone' => '+390884000306',
                'accent_color' => '#5B7F3A',
                'owner' => ['Lucia', 'Sacco', 'lucia.sacco'],
                'display_name' => 'Lucia',
                'collaborator' => [
                    'user' => ['Elena', 'Notarangelo', 'elena.notarangelo'],
                    'display_name' => 'Elena',
                    'hours' => [
                        2 => [['16:00', '20:00']],
                        4 => [['09:00', '13:00'], ['16:00', '20:00']],
                        5 => [['09:00', '13:00'], ['16:00', '20:00']],
                        6 => [['09:00', '13:00']],
                    ],
                    'services' => ['Epilazione gambe', 'Massaggio rilassante'],
                ],
                'booking_settings' => ['auto_confirm' => false, 'slot_interval_minutes' => 15, 'booking_horizon_days' => 60, 'cancellation_notice_hours' => 24, 'min_lead_time_minutes' => 120, 'max_future_bookings_per_customer' => 5],
                'opening_hours' => [
                    2 => [['09:00', '13:00'], ['16:00', '20:00']],
                    3 => [['09:00', '13:00'], ['16:00', '20:00']],
                    4 => [['09:00', '13:00'], ['16:00', '20:00']],
                    5 => [['09:00', '13:00'], ['16:00', '20:00']],
                    6 => [['09:00', '13:00'], ['15:30', '20:00']],
                ],
                'services' => [
                    ['Pulizia viso', 'Pulizia profonda con vapore e maschera.', 60, 10, '40'],
                    ['Epilazione gambe', 'Epilazione completa con cera.', 45, 5, '25'],
                    ['Massaggio rilassante', 'Massaggio total body con oli caldi.', 50, 10, '45'],
                    ['Manicure', 'Limatura, cuticole e smalto classico.', 30, 5, '15'],
                ],
                'guests' => [['Concetta', 'Gentile', '333 200 3011'], ['Antonella', 'Mazzone', '333 200 3012']],
            ],
        ];
    }
}
