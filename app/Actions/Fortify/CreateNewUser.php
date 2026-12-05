<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Actions\Consent\RecordConsent;
use App\Enums\ConsentType;
use App\Models\User;
use App\Support\EmailVerification;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules;
    use ProfileValidationRules;

    public function __construct(private readonly RecordConsent $recordConsent) {}

    /**
     * Validate and create a newly registered user, recording Terms/Privacy (and optional marketing) consents.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function create(array $input): User
    {
        $data = Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'accept_terms' => ['accepted'],
            'accept_privacy' => ['accepted'],
            'accept_marketing' => ['nullable', 'boolean'],
        ])->validate();

        return DB::transaction(function () use ($data): User {
            $user = User::create([
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'email' => Str::lower($data['email']),
                'phone' => Phone::toE164($data['phone'] ?? null),
                'password' => $data['password'],
            ]);

            $this->recordConsent->handle($user, ConsentType::Terms, true);
            $this->recordConsent->handle($user, ConsentType::Privacy, true);

            if (filter_var($data['accept_marketing'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                $this->recordConsent->handle($user, ConsentType::Marketing, true);
            }

            // AVANTI_SKIP_EMAIL_VERIFICATION: verified before the Registered event, so no link is e-mailed.
            EmailVerification::skipFor($user);

            return $user;
        });
    }
}
