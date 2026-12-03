<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Domain\Tenancy\ShopScope;
use App\Models\Shop;
use App\Models\ShopMember;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates and normalises service form input (shared by CreateService and UpdateService).
 *
 * Input keys (also the error keys shown by the UI): name, description, service_category_id,
 * duration_minutes, buffer_before_minutes, buffer_after_minutes, price (euros as typed, e.g.
 * "12,50"; empty = "prezzo su richiesta"), vat_rate, is_active, staff (list of shop_member ids).
 *
 * Category and staff ids are checked against the given shop: ids from the client are never trusted.
 */
final class ServiceInput
{
    /** Italian VAT rates accepted for services (22% standard, 10/5/4 reduced, 0 exempt). */
    public const array VAT_RATES = ['22.00', '10.00', '5.00', '4.00', '0.00'];

    public const string DEFAULT_VAT_RATE = '22.00';

    public const int MAX_DURATION = 480;

    public const int MAX_BUFFER = 120;

    /** € 100.000,00: generous upper bound that also keeps `price_cents` far from the column limit. */
    public const int MAX_PRICE_CENTS = 10_000_000;

    /**
     * @param  array<string, mixed>  $input
     * @return array{attributes: array<string, mixed>, staff: list<int>}
     *
     * @throws ValidationException
     */
    public static function validate(Shop $shop, array $input): array
    {
        $input['vat_rate'] = self::normaliseVatRate($input['vat_rate'] ?? self::DEFAULT_VAT_RATE);
        $input['buffer_before_minutes'] = self::blankToZero($input['buffer_before_minutes'] ?? 0);
        $input['buffer_after_minutes'] = self::blankToZero($input['buffer_after_minutes'] ?? 0);
        $input['service_category_id'] = self::blankToNull($input['service_category_id'] ?? null);
        $input['description'] = self::blankToNull($input['description'] ?? null);
        $input['price'] = self::blankToNull($input['price'] ?? null);
        $input['staff'] = array_values((array) ($input['staff'] ?? []));

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'service_category_id' => [
                'nullable', 'integer',
                Rule::exists('service_categories', 'id')->where('shop_id', $shop->id),
            ],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:'.self::MAX_DURATION, 'multiple_of:5'],
            'buffer_before_minutes' => ['required', 'integer', 'min:0', 'max:'.self::MAX_BUFFER, 'multiple_of:5'],
            'buffer_after_minutes' => ['required', 'integer', 'min:0', 'max:'.self::MAX_BUFFER, 'multiple_of:5'],
            'price' => ['nullable', 'string', 'max:20'],
            'vat_rate' => ['required', Rule::in(self::VAT_RATES)],
            'is_active' => ['boolean'],
            'staff' => ['array'],
            'staff.*' => ['integer', 'distinct'],
        ], [], self::attributeNames());

        $priceCents = null;

        $validator->after(function ($validator) use ($input, $shop, &$priceCents): void {
            if (is_string($input['price'])) {
                $priceCents = Money::parse($input['price']);

                if ($priceCents === null) {
                    $validator->errors()->add('price', __('services.validation.price_format'));
                } elseif ($priceCents > self::MAX_PRICE_CENTS) {
                    $validator->errors()->add('price', __('services.validation.price_max', ['max' => Money::format(self::MAX_PRICE_CENTS)]));
                }
            }

            $staffIds = array_filter($input['staff'], fn (mixed $id): bool => is_int($id) || (is_string($id) && ctype_digit($id)));

            if (count($staffIds) !== count($input['staff'])) {
                return; // already reported by the staff.* rule
            }

            if (self::assignableStaffIds($shop, array_map('intval', $staffIds)) !== count(array_unique(array_map('intval', $staffIds)))) {
                $validator->errors()->add('staff', __('services.validation.staff_invalid'));
            }
        });

        $validated = $validator->validate();

        return [
            'attributes' => [
                'name' => trim((string) $validated['name']),
                'description' => $validated['description'] ?? null,
                'service_category_id' => isset($validated['service_category_id']) ? (int) $validated['service_category_id'] : null,
                'duration_minutes' => (int) $validated['duration_minutes'],
                'buffer_before_minutes' => (int) $validated['buffer_before_minutes'],
                'buffer_after_minutes' => (int) $validated['buffer_after_minutes'],
                'price_cents' => $priceCents,
                'vat_rate' => $validated['vat_rate'],
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ],
            'staff' => array_values(array_unique(array_map('intval', $validated['staff'] ?? []))),
        ];
    }

    /**
     * Number of the given ids that are active, bookable members of the shop.
     *
     * @param  list<int>  $ids
     */
    private static function assignableStaffIds(Shop $shop, array $ids): int
    {
        if ($ids === []) {
            return 0;
        }

        return ShopMember::query()
            ->withoutGlobalScope(ShopScope::class)
            ->where('shop_id', $shop->id)
            ->where('is_active', true)
            ->where('is_bookable', true)
            ->whereIn('id', array_unique($ids))
            ->count();
    }

    /**
     * "22", 22, "22,0" and "22.00" all become "22.00"; anything else is returned untouched (and rejected).
     */
    private static function normaliseVatRate(mixed $value): mixed
    {
        if (is_string($value)) {
            $value = str_replace(',', '.', trim($value));
        }

        return is_numeric($value) ? number_format((float) $value, 2, '.', '') : $value;
    }

    private static function blankToNull(mixed $value): mixed
    {
        return is_string($value) && trim($value) === '' ? null : $value;
    }

    private static function blankToZero(mixed $value): mixed
    {
        return $value === null || (is_string($value) && trim($value) === '') ? 0 : $value;
    }

    /**
     * @return array<string, string>
     */
    private static function attributeNames(): array
    {
        return [
            'name' => __('services.fields.name'),
            'description' => __('services.fields.description'),
            'service_category_id' => __('services.fields.category'),
            'duration_minutes' => __('services.fields.duration'),
            'buffer_before_minutes' => __('services.fields.buffer_before'),
            'buffer_after_minutes' => __('services.fields.buffer_after'),
            'price' => __('services.fields.price'),
            'vat_rate' => __('services.fields.vat_rate'),
            'is_active' => __('services.fields.is_active'),
            'staff' => __('services.fields.staff'),
            'staff.*' => __('services.fields.staff'),
        ];
    }
}
