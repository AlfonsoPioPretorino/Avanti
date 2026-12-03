<?php

declare(strict_types=1);

namespace App\Actions\Shop;

use App\Domain\Branding\SocialLinks;
use App\Models\Shop;
use InvalidArgumentException;

/**
 * Saves social links as canonical URLs (see App\Domain\Branding\SocialLinks); blank networks are removed.
 */
final class UpdateSocialLinks
{
    /**
     * @param  array<string, string|null>  $input  network => URL or handle
     */
    public function handle(Shop $shop, array $input): Shop
    {
        $links = SocialLinks::normaliseAll($input);

        if ($links === null) {
            throw new InvalidArgumentException('Social links must be validated before saving.');
        }

        $shop->forceFill(['social_links' => $links === [] ? null : $links])->save();

        return $shop;
    }
}
