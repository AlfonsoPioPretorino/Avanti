<?php

declare(strict_types=1);

namespace App\Domain\Onboarding;

use App\Models\Shop;

/**
 * What a shop still needs before it can be published (docs/01-PRODUCT-SPEC.md §4.6).
 *
 * Derived from the shop's data every time (no progress column): editing the shop elsewhere (settings,
 * services, staff pages) updates the checklist automatically. Branding is optional.
 */
final readonly class OnboardingChecklist
{
    /** Items that must be done before publishing, in wizard order. */
    public const array REQUIRED = ['basics', 'address', 'hours', 'services', 'staff'];

    public const array OPTIONAL = ['branding'];

    /**
     * @param  array<string, bool>  $items  item => done
     */
    private function __construct(public array $items) {}

    public static function for(Shop $shop): self
    {
        $filled = static fn (mixed $value): bool => is_string($value) && trim($value) !== '';

        return new self([
            'basics' => $filled($shop->name) && $shop->category_id > 0,
            'address' => $filled($shop->getAttribute('address_line'))
                && $filled($shop->getAttribute('postal_code'))
                && $filled($shop->getAttribute('city'))
                && $filled($shop->getAttribute('province')),
            'hours' => $shop->openingHours()->exists(),
            'services' => $shop->services()->where('is_active', true)->exists(),
            'staff' => $shop->members()->where('is_active', true)->where('is_bookable', true)->exists(),
            'branding' => $filled($shop->getAttribute('logo_path'))
                || $filled($shop->getAttribute('cover_path'))
                || $filled($shop->getAttribute('accent_color')),
        ]);
    }

    public function isDone(string $item): bool
    {
        return $this->items[$item] ?? false;
    }

    public static function isOptional(string $item): bool
    {
        return in_array($item, self::OPTIONAL, true);
    }

    /**
     * Required items that are not done yet, in wizard order.
     *
     * @return list<string>
     */
    public function missing(): array
    {
        return array_values(array_filter(self::REQUIRED, fn (string $item): bool => ! $this->isDone($item)));
    }

    public function canPublish(): bool
    {
        return $this->missing() === [];
    }

    public function completedCount(): int
    {
        return count(array_filter($this->items));
    }

    public function totalCount(): int
    {
        return count($this->items);
    }

    public static function label(string $item): string
    {
        return __('onboarding.checklist.'.$item);
    }
}
