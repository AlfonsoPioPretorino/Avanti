<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\Service;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateService
{
    public function __construct(private readonly SyncServiceStaff $syncStaff) {}

    /**
     * @param  array<string, mixed>  $input  see ServiceInput
     *
     * @throws ValidationException
     */
    public function handle(Shop $shop, array $input): Service
    {
        $data = ServiceInput::validate($shop, $input);

        return DB::transaction(function () use ($shop, $data): Service {
            $service = new Service($data['attributes']);
            $service->shop_id = $shop->id;
            $service->sort_order = ((int) $shop->services()->withTrashed()->max('sort_order')) + 1;
            $service->save();

            $this->syncStaff->handle($service, $data['staff']);

            return $service;
        });
    }
}
