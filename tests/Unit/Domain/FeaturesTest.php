<?php

declare(strict_types=1);

use App\Domain\Features\Features;
use App\Models\Shop;

it('disables every paid feature on the free plan', function (string $feature) {
    $shop = new Shop;

    expect(Features::for($shop)->enabled($feature))->toBeFalse();
})->with([Features::SMS, Features::WHATSAPP, Features::ONLINE_PAYMENTS, Features::DEPOSITS, Features::WAITING_LIST]);

it('treats unknown features and plans as disabled', function () {
    $shop = new Shop;
    $shop->plan_code = 'enterprise';

    expect(Features::for($shop)->enabled('teleport'))->toBeFalse()
        ->and(Features::for(new Shop)->disabled('teleport'))->toBeTrue();
});
