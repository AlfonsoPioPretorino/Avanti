<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\ShopMember;
use Illuminate\Support\Str;

/**
 * Invitation tokens: 64 random characters sent only in the (signed) e-mail link; the database
 * keeps a SHA-256 hash, compared in constant time.
 */
final class InvitationToken
{
    /**
     * @return array{plain: string, hash: string}
     */
    public static function generate(): array
    {
        $plain = Str::random(64);

        return ['plain' => $plain, 'hash' => self::hash($plain)];
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public static function matches(ShopMember $member, string $plain): bool
    {
        $stored = $member->getAttribute('invitation_token');

        return is_string($stored) && $plain !== '' && hash_equals($stored, self::hash($plain));
    }
}
