<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\ServiceCategory;
use App\Models\Shop;
use Illuminate\Validation\ValidationException;

final class UpdateServiceCategory
{
    /**
     * @throws ValidationException
     */
    public function handle(ServiceCategory $category, string $name, string $errorKey = 'name'): ServiceCategory
    {
        /** @var Shop $shop */
        $shop = $category->shop()->firstOrFail();

        $category->name = ServiceCategoryInput::validate($shop, $name, $category->id, $errorKey);
        $category->save();

        return $category;
    }
}
