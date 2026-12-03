<?php

declare(strict_types=1);

use App\Domain\Branding\SocialLinks;

it('normalises handles and URLs to canonical profile URLs', function (string $network, string $input, string $expected) {
    expect(SocialLinks::normalise($network, $input))->toBe($expected);
})->with([
    ['instagram', 'barberia.demo', 'https://www.instagram.com/barberia.demo'],
    ['instagram', '@barberia_demo', 'https://www.instagram.com/barberia_demo'],
    ['instagram', 'instagram.com/barberia.demo/', 'https://www.instagram.com/barberia.demo'],
    ['instagram', 'https://www.instagram.com/barberia.demo/reels/?hl=it', 'https://www.instagram.com/barberia.demo'],
    ['facebook', 'BarberiaDemo', 'https://www.facebook.com/BarberiaDemo'],
    ['facebook', 'https://m.facebook.com/barberia-demo', 'https://www.facebook.com/barberia-demo'],
    ['facebook', 'https://www.facebook.com/profile.php?id=100012345678', 'https://www.facebook.com/profile.php?id=100012345678'],
    ['tiktok', '@barberia.demo', 'https://www.tiktok.com/@barberia.demo'],
    ['tiktok', 'https://www.tiktok.com/@barberia.demo?lang=it', 'https://www.tiktok.com/@barberia.demo'],
    ['whatsapp', '333 123 4567', 'https://wa.me/393331234567'],
    ['whatsapp', '+39 333 1234567', 'https://wa.me/393331234567'],
    ['whatsapp', 'https://wa.me/393331234567', 'https://wa.me/393331234567'],
    ['whatsapp', 'https://api.whatsapp.com/send?phone=393331234567', 'https://wa.me/393331234567'],
]);

it('rejects invalid input', function (string $network, string $input) {
    expect(SocialLinks::normalise($network, $input))->toBeNull();
})->with([
    ['instagram', 'https://evil.example.com/barberia'],
    ['instagram', 'barberia demo'],
    ['instagram', str_repeat('a', 31)],
    ['tiktok', 'a'],
    ['whatsapp', '12'],
    ['whatsapp', 'ciao'],
    ['myspace', 'barberia'],
]);

it('normalises a whole set, dropping blanks, or returns null if one is invalid', function () {
    expect(SocialLinks::normaliseAll(['instagram' => '@demo', 'facebook' => '', 'tiktok' => null, 'whatsapp' => '3331234567']))
        ->toBe(['instagram' => 'https://www.instagram.com/demo', 'whatsapp' => 'https://wa.me/393331234567'])
        ->and(SocialLinks::normaliseAll(['instagram' => 'not valid!']))->toBeNull();
});
