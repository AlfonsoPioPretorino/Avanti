<?php

declare(strict_types=1);

use App\Livewire\Shop\Customers\CustomerIndex;
use App\Livewire\Shop\Customers\ShowCustomer;
use Illuminate\Support\Facades\Route;

/*
| Customers CRM-lite (Phase 3). {customer} is bound by ulid and scoped to the {shop} through
| Shop::customers(): another shop's (or a soft-deleted) customer gives 404 before the policy runs.
*/

Route::scopeBindings()->group(function (): void {
    Route::get('/clienti', CustomerIndex::class)->name('customers.index');
    Route::get('/clienti/{customer}', ShowCustomer::class)->name('customers.show');
});
