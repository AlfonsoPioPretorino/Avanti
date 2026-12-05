<?php

declare(strict_types=1);

namespace App\Domain\Discovery;

use App\Domain\Booking\ShopCalendar;
use App\Domain\Branding\AccentColor;
use App\Domain\Branding\SocialLinks;
use App\Domain\Geo\Coordinates;
use App\Domain\Geo\MapTiles;
use App\Domain\Geo\ShopLocation;
use App\Domain\Hours\TimeRange;
use App\Domain\Hours\WeeklySchedule;
use App\Domain\Media\ImageProcessor;
use App\Domain\Ratings\RatingSummary;
use App\Domain\Shop\PublicUrl;
use App\Models\Closure;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Models\ShopPhoto;
use App\Support\Seo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Read model of the public shop page `/s/{slug}` (docs/01-PRODUCT-SPEC.md §4.3). Loads everything
 * the page shows in a fixed number of queries; only public data (active services, active bookable
 * staff, no internal fields).
 */
final readonly class PublicShopProfile
{
    public const int CLOSURES_DAYS = 30;

    /**
     * @param  array<int, list<string>>  $hours  ISO day => ["09:00–13:00", …] (empty = closed)
     * @param  Collection<int, Closure>  $closures
     * @param  list<array{name: string|null, services: Collection<int, Service>}>  $serviceGroups
     * @param  Collection<int, ShopMember>  $staff
     * @param  Collection<int, ShopPhoto>  $photos
     * @param  array<string, string>  $socialLinks  network => https URL
     */
    public function __construct(
        public Shop $shop,
        public string $accent,
        public ?string $logoUrl,
        public ?string $coverUrl,
        public string $url,
        public array $hours,
        public Collection $closures,
        public array $serviceGroups,
        public Collection $staff,
        public Collection $photos,
        public array $socialLinks,
        public ?string $website,
    ) {}

    /** Null when the shop is missing or not publicly visible (draft, suspended, unpublished, deleted). */
    public static function find(string $slug, ?CarbonImmutable $now = null): ?self
    {
        $shop = Shop::query()->publiclyVisible()->where('slug', $slug)->with('category')->first();

        return $shop === null ? null : self::for($shop, $now);
    }

    public static function for(Shop $shop, ?CarbonImmutable $now = null): self
    {
        $now ??= CarbonImmutable::now();
        $images = app(ImageProcessor::class);
        $today = $now->setTimezone($shop->timezone)->toDateString();

        $shop->load([
            'openingHours',
            'photos',
            'services' => fn ($query) => $query->where('is_active', true)->orderBy('sort_order')->orderBy('name'),
            'serviceCategories' => fn ($query) => $query->orderBy('sort_order')->orderBy('name'),
            'members' => fn ($query) => $query->where('is_active', true)->where('is_bookable', true)->orderBy('sort_order')->orderBy('display_name'),
            'members.user:id,avatar_path',
        ]);

        $closures = $shop->closures()
            ->overlapping($today, ShopCalendar::addDays($today, self::CLOSURES_DAYS))
            ->orderBy('starts_on')
            ->get();

        return new self(
            shop: $shop,
            accent: AccentColor::effective($shop->getAttribute('accent_color')),
            logoUrl: $images->url($shop->getAttribute('logo_path')),
            coverUrl: $images->url($shop->getAttribute('cover_path')),
            url: PublicUrl::for($shop),
            hours: self::hours(WeeklySchedule::fromRows($shop->openingHours)),
            closures: $closures,
            serviceGroups: self::serviceGroups($shop->services, $shop->serviceCategories),
            staff: $shop->members,
            photos: $shop->photos->take(ShopPhoto::MAX_PER_SHOP)->values(),
            socialLinks: self::socialLinks($shop->social_links),
            website: self::safeUrl($shop->getAttribute('website')),
        );
    }

    /** Absolute image for Open Graph: the cover, else the logo, else Avanti's brand image. */
    public function ogImage(): string
    {
        return $this->coverUrl ?? $this->logoUrl ?? Seo::defaultImage();
    }

    /** Gallery photo, or a member's photo (falls back to the linked user's profile picture). */
    public function photoUrl(ShopMember|ShopPhoto $model): ?string
    {
        return $model instanceof ShopPhoto
            ? app(ImageProcessor::class)->url($model->path)
            : $model->photoUrl();
    }

    /** "Via Roma 1, 20121 Milano (MI)"; null without address. */
    public function address(): ?string
    {
        $shop = $this->shop;
        $street = trim((string) $shop->getAttribute('address_line'));
        $town = trim(implode(' ', array_filter([
            $shop->getAttribute('postal_code'),
            $shop->getAttribute('city'),
            filled($shop->getAttribute('province')) ? '('.$shop->getAttribute('province').')' : null,
        ])));

        $address = implode(', ', array_filter([$street, $town], fn (string $part): bool => $part !== ''));

        return $address === '' ? null : $address;
    }

    /** The map pin; null when the shop has not been located yet. */
    public function coordinates(): ?Coordinates
    {
        return ShopLocation::coordinates($this->shop);
    }

    /**
     * Settings for the `shopMap` Alpine component; null without a pin.
     *
     * @return array<string, mixed>|null
     */
    public function mapConfig(): ?array
    {
        $point = $this->coordinates();

        return $point === null ? null : [
            'tiles' => MapTiles::config(),
            'lat' => $point->latitude,
            'lng' => $point->longitude,
            'color' => $this->accent,
            'label' => __('maps.shop.pin', ['shop' => $this->shop->name]),
        ];
    }

    /** Directions from the visitor's position (Google Maps: the app most people in Italy have on their phone). */
    public function directionsUrl(): ?string
    {
        $point = $this->coordinates();

        return $point === null ? null : 'https://www.google.com/maps/dir/?api=1&destination='.$point->latitude.','.$point->longitude;
    }

    public function openStreetMapUrl(): ?string
    {
        $point = $this->coordinates();

        return $point === null ? null : "https://www.openstreetmap.org/?mlat={$point->latitude}&mlon={$point->longitude}#map=17/{$point->latitude}/{$point->longitude}";
    }

    public function hasServices(): bool
    {
        return $this->serviceGroups !== [];
    }

    /** Schema.org LocalBusiness for search engines (public data only). */
    public function structuredData(): string
    {
        $shop = $this->shop;
        $data = array_filter([
            '@context' => 'https://schema.org',
            '@type' => 'LocalBusiness',
            'name' => $shop->name,
            'description' => filled($shop->getAttribute('description')) ? Seo::description($shop->getAttribute('description')) : null,
            'url' => $this->url,
            'image' => $this->coverUrl ?? $this->logoUrl,
            'logo' => $this->logoUrl,
            'telephone' => $shop->getAttribute('phone'),
            'email' => $shop->getAttribute('email'),
            'address' => filled($shop->getAttribute('city')) ? array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $shop->getAttribute('address_line'),
                'postalCode' => $shop->getAttribute('postal_code'),
                'addressLocality' => $shop->getAttribute('city'),
                'addressRegion' => $shop->getAttribute('province'),
                'addressCountry' => $shop->getAttribute('country'),
            ]) : null,
            'geo' => ($point = $this->coordinates()) === null ? null : [
                '@type' => 'GeoCoordinates',
                'latitude' => $point->latitude,
                'longitude' => $point->longitude,
            ],
            'sameAs' => array_values($this->socialLinks) ?: null,
            'aggregateRating' => $this->aggregateRating(),
        ]);

        return (string) json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /**
     * Schema.org AggregateRating, only from RatingRules::MIN_FOR_AVERAGE published ratings (docs/09-RATINGS.md §4).
     *
     * @return array<string, mixed>|null
     */
    private function aggregateRating(): ?array
    {
        $summary = RatingSummary::for($this->shop);

        return $summary->showsAverage() ? [
            '@type' => 'AggregateRating',
            'ratingValue' => round((float) $summary->average, 1),
            'ratingCount' => $summary->count,
            'bestRating' => 5,
            'worstRating' => 1,
        ] : null;
    }

    /**
     * @return array<int, list<string>>
     */
    private static function hours(WeeklySchedule $schedule): array
    {
        return array_map(
            fn (array $ranges): array => array_map(fn (TimeRange $range): string => $range->start().'–'.$range->end(), $ranges),
            $schedule->days(),
        );
    }

    /**
     * Groups in service-category order; uncategorised services last (name null). Empty groups are dropped.
     *
     * @param  Collection<int, Service>  $services
     * @param  Collection<int, ServiceCategory>  $categories
     * @return list<array{name: string|null, services: Collection<int, Service>}>
     */
    private static function serviceGroups(Collection $services, Collection $categories): array
    {
        $byCategory = $services->groupBy(fn (Service $service): int => $service->service_category_id ?? 0);
        $groups = [];

        foreach ($categories as $category) {
            if ($byCategory->has($category->id)) {
                $groups[] = ['name' => $category->name, 'services' => $byCategory->get($category->id)->values()];
            }
        }

        // Services without a category, or whose category is not in this shop's list.
        $known = $categories->pluck('id')->all();
        $others = $services->filter(fn (Service $service): bool => ! in_array($service->service_category_id, $known, true))->values();

        if ($others->isNotEmpty()) {
            $groups[] = ['name' => $groups === [] ? null : (string) __('public.shop.services_other'), 'services' => $others];
        }

        return $groups;
    }

    /**
     * Only canonical https links of known networks (they are normalised on save; this guards old/odd data).
     *
     * @param  array<string, string|null>|null  $links
     * @return array<string, string>
     */
    private static function socialLinks(?array $links): array
    {
        $safe = [];

        foreach (SocialLinks::NETWORKS as $network) {
            $url = $links[$network] ?? null;

            if (is_string($url) && str_starts_with($url, 'https://')) {
                $safe[$network] = $url;
            }
        }

        return $safe;
    }

    private static function safeUrl(mixed $url): ?string
    {
        return is_string($url) && preg_match('#^https?://#i', $url) === 1 ? $url : null;
    }
}
