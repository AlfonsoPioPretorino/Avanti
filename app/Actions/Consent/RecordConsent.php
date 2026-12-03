<?php

declare(strict_types=1);

namespace App\Actions\Consent;

use App\Enums\ConsentType;
use App\Models\Consent;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Appends a consent row (grant or withdrawal) with the current document version,
 * the client IP and user agent. Consents are never updated in place.
 */
final class RecordConsent
{
    public function handle(User $user, ConsentType $type, bool $granted, ?Request $request = null): Consent
    {
        $request ??= request();

        return $user->consents()->create([
            'type' => $type,
            'granted' => $granted,
            'document_version' => self::documentVersion($type),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, '') ?: null,
        ]);
    }

    public static function documentVersion(ConsentType $type): string
    {
        return (string) config('avanti.legal.'.$type->value.'_version');
    }
}
