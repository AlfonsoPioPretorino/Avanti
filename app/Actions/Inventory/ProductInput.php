<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Actions\Service\ServiceInput;
use App\Models\Product;
use App\Models\Shop;
use App\Support\Money;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Validates and normalises the product form (shared by CreateProduct and UpdateProduct).
 *
 * Input keys (also the error keys shown by the UI): name, category, sku, barcode, price and cost (euros
 * as typed, e.g. "12,50"; cost may be empty), vat_rate, low_stock_threshold (empty = no alert),
 * is_active, initial_stock (create only). SKU and barcode are unique per shop.
 */
final class ProductInput
{
    /** € 10.000,00 per unit: generous for retail products, keeps sale totals far from the column limit. */
    public const int MAX_PRICE_CENTS = 1_000_000;

    public const int MAX_QUANTITY = 99_999;

    /**
     * @param  array<string, mixed>  $input
     * @return array{attributes: array<string, mixed>, initial_stock: int}
     *
     * @throws ValidationException
     */
    public static function validate(Shop $shop, array $input, ?Product $product = null): array
    {
        foreach (['category', 'sku', 'barcode', 'cost', 'low_stock_threshold', 'initial_stock'] as $key) {
            $input[$key] = self::blankToNull($input[$key] ?? null);
        }
        foreach (['name', 'category', 'sku', 'barcode'] as $key) {
            $input[$key] = is_string($input[$key] ?? null) ? trim($input[$key]) : ($input[$key] ?? null);
        }
        $input['price'] = is_string($input['price'] ?? null) ? trim($input['price']) : '';
        $input['vat_rate'] = self::normaliseVatRate($input['vat_rate'] ?? ServiceInput::DEFAULT_VAT_RATE);

        $unique = fn (string $column) => Rule::unique('products', $column)
            ->where('shop_id', $shop->id)
            ->ignore($product?->id);

        $validator = Validator::make($input, [
            'name' => ['required', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'sku' => ['nullable', 'string', 'max:64', $unique('sku')],
            'barcode' => ['nullable', 'string', 'max:64', 'regex:/^[0-9A-Za-z\-]+$/', $unique('barcode')],
            'price' => ['required', 'string', 'max:20'],
            'cost' => ['nullable', 'string', 'max:20'],
            'vat_rate' => ['required', Rule::in(ServiceInput::VAT_RATES)],
            'low_stock_threshold' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
            'is_active' => ['boolean'],
            'initial_stock' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_QUANTITY],
        ], [
            'sku.unique' => __('inventory.validation.sku_taken'),
            'barcode.unique' => __('inventory.validation.barcode_taken'),
            'barcode.regex' => __('inventory.validation.barcode_format'),
        ], self::attributeNames());

        $priceCents = null;
        $costCents = null;

        $validator->after(function ($validator) use ($input, &$priceCents, &$costCents): void {
            if ($input['price'] !== '') {
                $priceCents = self::parseMoney($validator, 'price', $input['price']);
            }

            if (is_string($input['cost'])) {
                $costCents = self::parseMoney($validator, 'cost', $input['cost']);
            }
        });

        $validated = $validator->validate();

        return [
            'attributes' => [
                'name' => (string) $validated['name'],
                'category' => $validated['category'] ?? null,
                'sku' => $validated['sku'] ?? null,
                'barcode' => $validated['barcode'] ?? null,
                'price_cents' => (int) $priceCents,
                'cost_cents' => $costCents,
                'vat_rate' => $validated['vat_rate'],
                'low_stock_threshold' => isset($validated['low_stock_threshold']) ? (int) $validated['low_stock_threshold'] : null,
                'is_active' => (bool) ($validated['is_active'] ?? true),
            ],
            'initial_stock' => (int) ($validated['initial_stock'] ?? 0),
        ];
    }

    /**
     * Euros as typed → cents, adding a field error when invalid or above the maximum.
     */
    public static function parseMoney(\Illuminate\Validation\Validator $validator, string $field, string $value): ?int
    {
        $cents = Money::parse($value);

        if ($cents === null) {
            $validator->errors()->add($field, __('inventory.validation.money_format'));

            return null;
        }

        if ($cents > self::MAX_PRICE_CENTS) {
            $validator->errors()->add($field, __('inventory.validation.money_max', ['max' => Money::format(self::MAX_PRICE_CENTS)]));

            return null;
        }

        return $cents;
    }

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

    /**
     * @return array<string, string>
     */
    private static function attributeNames(): array
    {
        return [
            'name' => __('inventory.fields.name'),
            'category' => __('inventory.fields.category'),
            'sku' => __('inventory.fields.sku'),
            'barcode' => __('inventory.fields.barcode'),
            'price' => __('inventory.fields.price'),
            'cost' => __('inventory.fields.cost'),
            'vat_rate' => __('inventory.fields.vat_rate'),
            'low_stock_threshold' => __('inventory.fields.low_stock_threshold'),
            'is_active' => __('inventory.fields.is_active'),
            'initial_stock' => __('inventory.fields.initial_stock'),
        ];
    }
}
