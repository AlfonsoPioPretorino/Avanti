<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Legal documents
    |--------------------------------------------------------------------------
    |
    | Versions of the documents a user consents to. Stored on every `consents` row
    | (document_version), so bump them whenever the text changes materially.
    |
    */
    'legal' => [
        'terms_version' => '2026-12-01',
        'privacy_version' => '2026-12-01',
        'marketing_version' => '2026-12-01',
    ],

    /*
    |--------------------------------------------------------------------------
    | First Super Admin (database/seeders/SuperAdminSeeder.php)
    |--------------------------------------------------------------------------
    |
    | Created by `php artisan db:seed` when missing. Locally the password falls back to
    | "password"; in production the seeder refuses to run without AVANTI_ADMIN_PASSWORD.
    | More admins: `php artisan avanti:make-super-admin <email>`.
    |
    */
    'super_admin' => [
        'email' => env('AVANTI_ADMIN_EMAIL', 'admin@avanti.test'),
        'password' => env('AVANTI_ADMIN_PASSWORD'),
        'first_name' => env('AVANTI_ADMIN_FIRST_NAME', 'Admin'),
        'last_name' => env('AVANTI_ADMIN_LAST_NAME', 'Avanti'),
    ],

    /*
    |--------------------------------------------------------------------------
    | App version (shown on pilot feedback reports)
    |--------------------------------------------------------------------------
    |
    | Set at deploy (e.g. the git commit). Empty → App\Domain\Feedback\AppVersion reads the short commit
    | from .git, or reports none.
    |
    */
    'version' => env('AVANTI_VERSION'),

    /*
    |--------------------------------------------------------------------------
    | Skip the e-mail verification (App\Support\EmailVerification)
    |--------------------------------------------------------------------------
    |
    | For local/test setups without a working e-mail service: accounts are treated as verified without
    | clicking the link. Ignored when APP_ENV=production.
    |
    */
    'skip_email_verification' => (bool) env('AVANTI_SKIP_EMAIL_VERIFICATION', false),

    /*
    |--------------------------------------------------------------------------
    | Pilot feedback (docs/10-PILOT-FEEDBACK.md)
    |--------------------------------------------------------------------------
    |
    | Off by default: no button, no trail recorded. Existing reports are still pruned after
    | `retention_days`. The request ID (X-Request-Id, log context) is always on.
    |
    */
    'feedback' => [
        'enabled' => (bool) env('AVANTI_FEEDBACK_ENABLED', false),
        'trail_size' => 30,
        'retention_days' => 180,
        'per_hour' => 5,
        'per_day' => 20,
    ],

];
