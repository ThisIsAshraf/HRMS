<?php

declare(strict_types=1);

namespace App\Domains\Identity\Hashing;

use App\Domains\Identity\Services\PortablePasswordService;
use Illuminate\Hashing\BcryptHasher;

class PortableBcryptHasher extends BcryptHasher
{
    public function __construct(
        array $options = [],
        private readonly ?PortablePasswordService $portableService = null,
    ) {
        $options['verify'] = false;
        parent::__construct($options);
    }

    public function make(#[\SensitiveParameter] $value, array $options = []): string
    {
        $rounds = isset($options['rounds']) ? (int) $options['rounds'] : $this->rounds;

        return ($this->portableService ?? app(PortablePasswordService::class))
            ->make((string) $value, $rounds);
    }

    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
    {
        if (! is_string($hashedValue) || $hashedValue === '') {
            return false;
        }

        return ($this->portableService ?? app(PortablePasswordService::class))
            ->verify((string) $value, $hashedValue);
    }

    public function needsRehash($hashedValue, array $options = []): bool
    {
        if (! is_string($hashedValue) || $hashedValue === '') {
            return true;
        }

        if (! str_starts_with($hashedValue, '$2y$')) {
            return true;
        }

        return parent::needsRehash($hashedValue, $options);
    }
}
