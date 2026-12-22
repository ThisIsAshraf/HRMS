<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domains\Identity\Hashing\PortableBcryptHasher;
use App\Domains\Identity\Services\PortablePasswordService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\ServiceProvider;

class PortableHashingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PortablePasswordService::class);
    }

    public function boot(): void
    {
        config([
            'hashing.driver' => 'bcrypt',
            'hashing.bcrypt.verify' => false,
        ]);

        $creator = static function ($app): PortableBcryptHasher {
            return new PortableBcryptHasher(
                (array) $app['config']->get('hashing.bcrypt', []),
                $app->make(PortablePasswordService::class),
            );
        };

        foreach (['bcrypt', 'argon', 'argon2id'] as $driver) {
            Hash::extend($driver, $creator);
        }

        $root = Hash::getFacadeRoot();
        if (is_object($root) && method_exists($root, 'forgetDrivers')) {
            $root->forgetDrivers();
        }
    }
}
