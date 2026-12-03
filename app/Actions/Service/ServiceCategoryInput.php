<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\Shop;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class ServiceCategoryInput
{
    /**
     * @throws ValidationException
     */
    public static function validate(Shop $shop, string $name, ?int $ignoreId = null, string $errorKey = 'name'): string
    {
        $name = trim($name);

        Validator::make([$errorKey => $name], [
            $errorKey => [
                'required', 'string', 'max:100',
                Rule::unique('service_categories', 'name')->where('shop_id', $shop->id)->ignore($ignoreId),
            ],
        ], [
            $errorKey.'.unique' => __('services.validation.category_exists'),
        ], [
            $errorKey => __('services.fields.category_name'),
        ])->validate();

        return $name;
    }
}
