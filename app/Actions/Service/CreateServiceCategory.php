<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\ServiceCategory;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

final class CreateServiceCategory
{
    /**
     * @throws ValidationException
     */
    public function handle(Shop $shop, string $name, string $errorKey = 'name'): ServiceCategory
    {
        $name = ServiceCategoryInput::validate($shop, $name, null, $errorKey);

        $category = new ServiceCategory(['name' => $name]);
        $category->shop_id = $shop->id;
        $category->sort_order = ((int) $shop->serviceCategories()->max('sort_order')) + 1;
        $category->save();

        return $category;
    }
}
