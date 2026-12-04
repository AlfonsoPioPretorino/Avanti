<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Domain\Account\AccountArea;
use Illuminate\Http\RedirectResponse;

/**
 * "Area clienti" in the account menu of the shop area: back to the customer side, remembered on this
 * device so the next login lands there too (AccountArea).
 */
final class SwitchToCustomerAreaController
{
    public function __invoke(): RedirectResponse
    {
        AccountArea::remember(AccountArea::CUSTOMER);

        return redirect()->route('home');
    }
}
