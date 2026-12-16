<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default Hash Driver
    |--------------------------------------------------------------------------
    |
    | This option controls the default hash driver that will be used to hash
    | passwords for your application. By default, the bcrypt algorithm is
    | used; however, you remain free to modify this option if you wish.
    |
    | Supported: "bcrypt", "argon", "argon2id"
    |
    */

    'driver' => env('HASH_DRIVER', 'bcrypt'),

    /*
    |--------------------------------------------------------------------------
    | Bcrypt Options
    |--------------------------------------------------------------------------
    |
    | Here you may specify the configuration options that should be used when
    | passwords are being hashed using the Bcrypt algorithm. This will allow
    | you to control the amount of time it takes to hash the given password.
    |
    */

    'bcrypt' => [
        'rounds' => (int) env('BCRYPT_ROUNDS', 12),
        'verify' => (bool) env('HASH_VERIFY', false),
        'limit' => (int) env('BCRYPT_LIMIT', 72),
    ],

    /*
    |--------------------------------------------------------------------------
    | Argon Configuration
    |--------------------------------------------------------------------------
    |
    | Here you may specify the configuration options that should be used when
    | passwords are being hashed using the Argon algorithm. These will allow
    | you to control the amount of time it takes to hash the given password.
    |
    */

    'argon' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => (bool) env('HASH_VERIFY', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Argon2id Configuration
    |--------------------------------------------------------------------------
    |
    | Setting 'verify' => false prevents RuntimeException when verifying
    | legacy Bcrypt ($2y$) hashes while HASH_DRIVER is set to argon2id,
    | allowing seamless transparent rehashing upon login.
    |
    */

    'argon2id' => [
        'memory' => 65536,
        'threads' => 1,
        'time' => 4,
        'verify' => (bool) env('HASH_VERIFY', false),
    ],

    /*
    |--------------------------------------------------------------------------
    | Rehash On Login
    |--------------------------------------------------------------------------
    |
    | When enabled, Laravel will automatically rehash passwords using the
    | configured default driver whenever a user authenticates successfully.
    |
    */

    'rehash_on_login' => true,

];
