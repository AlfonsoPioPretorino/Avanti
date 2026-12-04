<?php

declare(strict_types=1);

namespace App\Enums;

/** Where a shop's map pin comes from (`shops.location_source`). */
enum LocationSource: string
{
    /** Computed from the address by the geocoder (recomputed when the address changes). */
    case Geocoded = 'geocoded';

    /** Placed by the owner on the map; kept until the address changes or the owner resets it. */
    case Manual = 'manual';

    public function label(): string
    {
        return __('maps.location_source.'.$this->value);
    }
}
