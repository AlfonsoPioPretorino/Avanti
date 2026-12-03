<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Models\User;
use Illuminate\Validation\Rule;

/**
 * Shared rules for the personal data a user enters at registration and on the profile page.
 */
trait ProfileValidationRules
{
    /**
     * @return array<string, array<int, mixed>>
     */
    protected function profileRules(?User $ignore = null): array
    {
        // The DB unique index on users.email covers soft-deleted rows too; account deletion
        // anonymises the email, which frees it for a new registration.
        $unique = Rule::unique(User::class, 'email');

        if ($ignore !== null) {
            $unique->ignore($ignore->id);
        }

        return [
            'first_name' => ['required', 'string', 'max:100'],
            'last_name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255', $unique],
            'phone' => ['nullable', 'string', 'max:30', 'phone:INTERNATIONAL,IT'],
        ];
    }
}
