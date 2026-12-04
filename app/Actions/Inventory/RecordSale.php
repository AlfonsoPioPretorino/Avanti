<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Domain\Inventory\InsufficientStock;
use App\Domain\Inventory\StockLedger;
use App\Enums\PaymentMethod;
use App\Enums\StockMovementType;
use App\Models\Appointment;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\ShopMember;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Records a product sale by $seller (an active member of the shop; the virtual owner of an impersonating
 * Super Admin is stored as no seller). No payment processing: the payment method is a label.
 *
 * Input keys (error keys):
 * - lines: list of {product: ulid, quantity: 1…999}; the same product twice is merged; at most 30 lines;
 * - customer: customer ulid (optional), a non-deleted customer of the same shop;
 * - appointment: appointment ulid (optional), of the same shop and visible to the seller
 *   (Appointment::visibleTo); its customer becomes the sale's customer, a different customer is refused;
 * - payment_method: PaymentMethod value (optional); note: ≤ 255 (optional).
 *
 * Every id comes from the client, so every lookup is filtered by the seller's shop_id.
 *
 * Stock: the products are locked in id order inside one transaction and each line is booked as a
 * `sale` movement; selling more than the stock is refused for the whole sale (stock never negative).
 */
final class RecordSale
{
    public const int MAX_LINES = 30;

    public const int MAX_LINE_QUANTITY = 999;

    /** € 1.000.000,00, far below the unsigned INT column limit. */
    public const int MAX_TOTAL_CENTS = 100_000_000;

    public function __construct(private readonly StockLedger $ledger) {}

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function handle(ShopMember $seller, array $input, ?User $actor = null): Sale
    {
        $shopId = $seller->shop_id;
        $input['note'] = is_string($input['note'] ?? null) && trim($input['note']) !== '' ? trim($input['note']) : null;
        foreach (['customer', 'appointment', 'payment_method'] as $key) {
            $input[$key] = is_string($input[$key] ?? null) && trim($input[$key]) !== '' ? trim($input[$key]) : null;
        }

        $validated = Validator::make($input, [
            'lines' => ['required', 'array', 'min:1', 'max:'.self::MAX_LINES],
            'lines.*.product' => ['required', 'string', 'max:26'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_LINE_QUANTITY],
            'customer' => ['nullable', 'string', 'max:26'],
            'appointment' => ['nullable', 'string', 'max:26'],
            'payment_method' => ['nullable', Rule::enum(PaymentMethod::class)],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'lines.required' => __('inventory.validation.no_lines'),
            'lines.min' => __('inventory.validation.no_lines'),
        ], [
            'lines' => __('inventory.fields.lines'),
            'lines.*.product' => __('inventory.fields.product'),
            'lines.*.quantity' => __('inventory.fields.quantity'),
            'customer' => __('inventory.fields.customer'),
            'appointment' => __('inventory.fields.appointment'),
            'payment_method' => __('inventory.fields.payment_method'),
            'note' => __('inventory.fields.note'),
        ])->validate();

        // Merge repeated products, keeping the first line index for error messages.
        $quantities = [];
        $lineIndex = [];
        foreach (array_values($validated['lines']) as $i => $line) {
            $ulid = (string) $line['product'];
            $quantities[$ulid] = ($quantities[$ulid] ?? 0) + (int) $line['quantity'];
            $lineIndex[$ulid] ??= $i;
        }

        $products = Product::query()->withoutGlobalScopes()
            ->where('shop_id', $shopId)
            ->whereNull('deleted_at')
            ->whereIn('ulid', array_keys($quantities))
            ->get()
            ->keyBy('ulid');

        $errors = [];
        foreach ($quantities as $ulid => $quantity) {
            $product = $products->get($ulid);
            if ($product === null || ! $product->is_active) {
                $errors["lines.{$lineIndex[$ulid]}.product"] = __('inventory.validation.product_unavailable');
            } elseif ($quantity > self::MAX_LINE_QUANTITY) {
                $errors["lines.{$lineIndex[$ulid]}.quantity"] = __('validation.max.numeric', ['attribute' => __('inventory.fields.quantity'), 'max' => self::MAX_LINE_QUANTITY]);
            }
        }

        [$customer, $appointment] = $this->resolveCustomerAndAppointment($seller, $validated, $errors);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        // Any ValidationException below rolls the whole transaction back: no sale, no movement.
        return DB::transaction(function () use ($seller, $validated, $quantities, $lineIndex, $products, $customer, $appointment, $actor): Sale {
            $locked = $this->ledger->lockMany($products->pluck('id')->map(fn (mixed $id): int => (int) $id)->values()->all());

            $lines = [];
            $total = 0;
            foreach ($quantities as $ulid => $quantity) {
                $product = $locked[(int) $products[$ulid]->id] ?? null;

                // Archived or deactivated between the form and the lock.
                if ($product === null || $product->trashed() || ! $product->is_active) {
                    throw ValidationException::withMessages([
                        "lines.{$lineIndex[$ulid]}.product" => __('inventory.validation.product_unavailable'),
                    ]);
                }

                $lines[] = ['product' => $product, 'quantity' => $quantity, 'index' => $lineIndex[$ulid]];
                $total += $product->price_cents * $quantity;
            }

            if ($total > self::MAX_TOTAL_CENTS) {
                throw ValidationException::withMessages(['lines' => __('inventory.validation.total_max')]);
            }

            $sale = new Sale;
            $sale->forceFill([
                'shop_id' => $seller->shop_id,
                'customer_id' => $customer?->id,
                'appointment_id' => $appointment?->id,
                'shop_member_id' => $seller->exists ? $seller->getKey() : null,
                'created_by_user_id' => $actor?->id,
                'payment_method' => $validated['payment_method'] ?? null,
                'total_cents' => $total,
                'note' => $validated['note'] ?? null,
                'sold_at' => CarbonImmutable::now(),
            ])->save();

            foreach ($lines as $line) {
                /** @var Product $product */
                $product = $line['product'];

                $item = new SaleItem;
                $item->forceFill([
                    'shop_id' => $sale->shop_id,
                    'sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_name' => $product->name,
                    'sku' => $product->sku,
                    'unit_price_cents' => $product->price_cents,
                    'vat_rate' => $product->vat_rate,
                    'quantity' => $line['quantity'],
                    'line_total_cents' => $product->price_cents * $line['quantity'],
                ])->save();

                try {
                    $this->ledger->record($product, StockMovementType::Sale, -$line['quantity'], [
                        'sale_item_id' => $item->id,
                        'user_id' => $actor?->id,
                    ]);
                } catch (InsufficientStock $e) {
                    throw ValidationException::withMessages([
                        "lines.{$line['index']}.quantity" => trans_choice('inventory.validation.insufficient_stock', $e->available, [
                            'count' => $e->available,
                            'name' => $product->name,
                        ]),
                    ]);
                }
            }

            return $sale;
        });
    }

    /**
     * @param  array<string, mixed>  $validated
     * @param  array<string, array<mixed>|string>  $errors
     *
     * @param-out array<string, array<mixed>|string>  $errors
     *
     * @return array{0: Customer|null, 1: Appointment|null}
     */
    private function resolveCustomerAndAppointment(ShopMember $seller, array $validated, array &$errors): array
    {
        $customer = null;
        $appointment = null;

        if (is_string($validated['customer'] ?? null)) {
            $customer = Customer::query()->withoutGlobalScopes()
                ->where('shop_id', $seller->shop_id)
                ->whereNull('deleted_at')
                ->where('ulid', $validated['customer'])
                ->first();

            if ($customer === null) {
                $errors['customer'] = __('inventory.validation.customer_invalid');
            }
        }

        if (is_string($validated['appointment'] ?? null)) {
            $appointment = Appointment::query()->withoutGlobalScopes()
                ->visibleTo($seller)
                ->where('ulid', $validated['appointment'])
                ->first();

            if ($appointment === null) {
                $errors['appointment'] = __('inventory.validation.appointment_invalid');
            } elseif ($customer !== null && $appointment->customer_id !== $customer->id) {
                $errors['appointment'] = __('inventory.validation.appointment_customer_mismatch');
            } elseif ($customer === null && ! isset($errors['customer'])) {
                $customer = Customer::query()->withoutGlobalScopes()
                    ->where('shop_id', $seller->shop_id)
                    ->whereNull('deleted_at')
                    ->find($appointment->customer_id);
            }
        }

        return [$customer, $appointment];
    }
}
