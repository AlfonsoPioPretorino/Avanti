<?php

declare(strict_types=1);

namespace App\Actions\Service;

use App\Models\Service;
use App\Models\Shop;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateService
{
    public function __construct(private readonly SyncServiceStaff $syncStaff) {}

    /**
     * @param  array<string, mixed>  $input  see ServiceInput
     *
     * @throws ValidationException
     */
    public function handle(Service $service, array $input): Service
    {
        /** @var Shop $shop */
        $shop = $service->shop()->firstOrFail();
        $data = ServiceInput::validate($shop, $input);

        return DB::transaction(function () use ($service, $data): Service {
            $service->fill($data['attributes'])->save();
            $this->syncStaff->handle($service, $data['staff']);

            return $service;
        });
    }
}
