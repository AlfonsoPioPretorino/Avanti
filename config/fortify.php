<?php

declare(strict_types=1);

use Laravel\Fortify\Features;

/*
|--------------------------------------------------------------------------
| Fortify (headless auth backend)
|--------------------------------------------------------------------------
|
| Views are our own Blade templates (registered in App\Providers\FortifyServiceProvider).
| URL segments are Italian (see `paths`); route names stay Fortify's English defaults
| (`login`, `register`, `password.request`, `verification.notice`, ...).
| Two-factor auth and passkeys are out of MVP scope and disabled.
|
*/

return [

    'guard' => 'web',

    'passwords' => 'users',

    'username' => 'email',

    'email' => 'email',

    'lowercase_usernames' => true,

    // Where users land after login / password reset / email verification. Later: the account area.
    'home' => '/',

    // After registration show the "check your inbox" notice instead of the home page.
    'redirects' => [
        'register' => '/email/verifica',
    ],

    'prefix' => '',

    'domain' => null,

    'middleware' => ['web'],

    /*
    | Named rate limiters (defined in FortifyServiceProvider). Fortify only wires `login`
    | (and `verification`) itself; `register` and `password-reset` are attached by
    | FortifyServiceProvider to the POST routes `register.store` and `password.email`.
    */
    'limiters' => [
        'login' => 'login',
        'register' => 'register',
        'password-reset' => 'password-reset',
        'verification' => '6,1',
    ],

    // Nested because Fortify reads them with dot notation: config('fortify.paths.password.request').
    'paths' => [
        'login' => '/accedi',
        'logout' => '/esci',
        'register' => '/registrati',
        'password' => [
            'request' => '/password-dimenticata',
            'email' => '/password-dimenticata',
            'reset' => '/reimposta-password/{token}',
            'update' => '/reimposta-password',
            'confirm' => '/account/conferma-password',
            'confirmation' => '/account/stato-conferma-password',
        ],
        'verification' => [
            'notice' => '/email/verifica',
            'verify' => '/email/verifica/{id}/{hash}',
            'send' => '/email/verifica/invia',
        ],
        'user-profile-information' => [
            'update' => '/account/profilo',
        ],
        'user-password' => [
            'update' => '/account/password',
        ],
    ],

    'views' => true,

    'features' => [
        Features::registration(),
        Features::resetPasswords(),
        Features::emailVerification(),
        Features::updateProfileInformation(),
        Features::updatePasswords(),
    ],

];
