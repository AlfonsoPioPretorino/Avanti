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

];
