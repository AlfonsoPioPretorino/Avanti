<?php

declare(strict_types=1);

use App\Domain\Branding\AccentColor;

/*
 * Colour tokens actually used for text, icons and control borders (docs/06-UI-GUIDELINES.md), checked with
 * the same WCAG contrast formula used for the shop accent colour. Hex values of the Tailwind 4 oklch tokens.
 */
describe('colour contrast of the design tokens (WCAG 2.1 AA)', function () {
    it('reaches 4.5:1 for text and 3:1 for control borders', function (string $foreground, string $background, float $minimum) {
        expect(AccentColor::contrastRatio($foreground, $background))->toBeGreaterThanOrEqual($minimum);
    })->with([
        // Text (4.5:1). Hex values of the Tailwind 4 oklch tokens used in the views.
        'ink on cream' => ['#1E2340', '#FBF5EE', 4.5],
        'stone-600 (muted) on cream' => ['#57534D', '#FBF5EE', 4.5],
        'stone-600 (muted) on stone-100' => ['#57534D', '#F5F5F4', 4.5],
        'stone-500 (placeholder) on white' => ['#79716B', '#FFFFFF', 4.5],
        'brand-700 (links) on cream' => ['#C2372E', '#FBF5EE', 4.5],
        'brand-700 on brand-50 (badge, active nav)' => ['#C2372E', '#FEF3EE', 4.5],
        'white on brand-700 (primary button)' => ['#FFFFFF', '#C2372E', 4.5],
        'white on red-700 (danger button)' => ['#FFFFFF', '#C10007', 4.5],
        'red-700 (errors) on white' => ['#C10007', '#FFFFFF', 4.5],
        'amber-800 on amber-50 (pending badge)' => ['#973C00', '#FFFBEB', 4.5],
        'emerald-800 on emerald-50 (completed badge)' => ['#006045', '#ECFDF5', 4.5],
        'stone-200 on ink (business CTA)' => ['#E7E5E4', '#1E2340', 4.5],
        // Non-text UI (3:1): form control borders, focus ring.
        'stone-500 control border on white' => ['#79716B', '#FFFFFF', 3.0],
        'red-600 error border on white' => ['#E7000B', '#FFFFFF', 3.0],
        'brand-700 focus ring on cream' => ['#C2372E', '#FBF5EE', 3.0],
    ]);

    it('keeps the brand gradient decorative (white text on its orange end fails)', function () {
        expect(AccentColor::contrastRatio('#FFFFFF', '#F47B45'))->toBeLessThan(4.5)
            ->and(AccentColor::contrastRatio('#D6D3D1', '#FFFFFF'))->toBeLessThan(3.0); // why borders moved off stone-300
    });
});
