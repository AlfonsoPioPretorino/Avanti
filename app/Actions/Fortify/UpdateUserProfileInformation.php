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
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;

class UpdateUserProfileInformation implements UpdatesUserProfileInformation
{
    use ProfileValidationRules;

    public function __construct(private readonly RecordConsent $recordConsent) {}

    /**
     * Validate and update the user's profile. Changing the email resets verification and
     * sends a new verification link; toggling marketing appends a consent row.
     *
     * @param  array<string, mixed>  $input
     *
     * @throws ValidationException
     */
    public function update(User $user, array $input): void
    {
        $data = Validator::make($input, [
            ...$this->profileRules($user),
            'marketing' => ['nullable', 'boolean'],
            'notify_reminders' => ['nullable', 'boolean'],
            'notify_rating_invitations' => ['nullable', 'boolean'],
        ])->validate();

        $email = Str::lower($data['email']);
        $emailChanged = $email !== $user->email;
        $marketing = filter_var($data['marketing'] ?? false, FILTER_VALIDATE_BOOLEAN);

        DB::transaction(function () use ($user, $data, $email, $emailChanged, $marketing): void {
            $user->forceFill([
                'first_name' => trim($data['first_name']),
                'last_name' => trim($data['last_name']),
                'email' => $email,
                'phone' => Phone::toE164($data['phone'] ?? null),
                'notify_reminders' => filter_var($data['notify_reminders'] ?? false, FILTER_VALIDATE_BOOLEAN),
                // Absent (an older form, an API call) keeps the current choice.
                'notify_rating_invitations' => array_key_exists('notify_rating_invitations', $data)
                    ? filter_var($data['notify_rating_invitations'], FILTER_VALIDATE_BOOLEAN)
                    : (bool) $user->notify_rating_invitations,
            ]);

            // AVANTI_SKIP_EMAIL_VERIFICATION: a new address stays verified, no link is e-mailed.
            $verifyAgain = $emailChanged && ! EmailVerification::skipped();

            if ($verifyAgain) {
                $user->email_verified_at = null;
            }

            $user->save();

            if ($marketing !== $user->hasGrantedConsent(ConsentType::Marketing)) {
                $this->recordConsent->handle($user, ConsentType::Marketing, $marketing);
            }
        });

        if ($emailChanged && ! EmailVerification::skipped()) {
            $user->sendEmailVerificationNotification();
        }
    }
}
