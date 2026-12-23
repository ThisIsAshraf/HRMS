<?php

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', App\Domains\Identity\Models\User::class),
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | Password Login
    |--------------------------------------------------------------------------
    |
    | When false, the login page hides email/password fields and the backend
    | rejects password authentication on POST /login and the mobile login API.
    | SSO remains available. Defaults to true so existing installs keep working.
    |
    */

    'password_login_enabled' => filter_var(env('AUTH_PASSWORD_LOGIN_ENABLED', true), FILTER_VALIDATE_BOOLEAN),

];
