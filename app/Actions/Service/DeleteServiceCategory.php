<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\ServiceCategory;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;

/**
 * Deletes a category; its services (soft-deleted ones included) become uncategorised. The FK
 * also nulls them, but doing it explicitly keeps the behaviour independent of the database.
 */
final class DeleteServiceCategory
{
    public function handle(ServiceCategory $category): void
    {
        /** @var Shop $shop */
        $shop = $category->shop()->firstOrFail();

        DB::transaction(function () use ($shop, $category): void {
            $shop->services()->withTrashed()
                ->where('service_category_id', $category->id)
                ->update(['service_category_id' => null]);

            $category->delete();
        });
    }
}
