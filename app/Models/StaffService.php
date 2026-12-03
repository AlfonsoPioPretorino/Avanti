<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\BelongsToShop;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot "staff member performs service". Carries `shop_id` like every tenant table; the
 * BelongsToShop creating hook fills it from the CurrentShop or refuses a mismatching one.
 * Same-shop consistency of member and service is enforced by the actions that attach.
 *
 * @property int $id
 * @property int $shop_id
 * @property int $shop_member_id
 * @property int $service_id
 */
class StaffService extends Pivot
{
    use BelongsToShop;

    protected $table = 'staff_service';

    public $incrementing = true;
}
