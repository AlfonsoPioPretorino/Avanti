<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Models\Shop;
use App\Rules\CodiceFiscale;
use App\Rules\CodiceSdi;
use App\Rules\PartitaIva;
use App\Rules\Pec;

/**
 * Optional Italian business data (Ragione sociale, P.IVA, CF, PEC, SDI), stored normalised.
 * Input is already validated with the rules in app/Rules.
 */
final class UpdateBusinessData
{
    /**
     * @param  array{legal_name?: string|null, vat_number?: string|null, tax_code?: string|null, pec?: string|null, sdi_code?: string|null}  $data
     */
    public function handle(Shop $shop, array $data): Shop
    {
        $value = static function (?string $raw, ?callable $normalise = null): ?string {
            $raw = $raw === null ? null : trim($raw);

            if ($raw === null || $raw === '') {
                return null;
            }

            return $normalise === null ? $raw : $normalise($raw);
        };

        $shop->fill([
            'legal_name' => $value($data['legal_name'] ?? null),
            'vat_number' => $value($data['vat_number'] ?? null, PartitaIva::normalise(...)),
            'tax_code' => $value($data['tax_code'] ?? null, CodiceFiscale::normalise(...)),
            'pec' => $value($data['pec'] ?? null, Pec::normalise(...)),
            'sdi_code' => $value($data['sdi_code'] ?? null, CodiceSdi::normalise(...)),
        ])->save();

        return $shop;
    }
}
