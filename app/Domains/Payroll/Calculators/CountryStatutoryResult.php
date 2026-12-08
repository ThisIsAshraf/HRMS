<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Calculators;

final readonly class CountryStatutoryResult
{
    /**
     * @param  array<int, array{code: string, name: string, entry_type: string, amount: string}>  $lines
     */
    public function __construct(
        public string $taxAmount,
        public string $statutoryEmployeeAmount,
        public string $statutoryEmployerAmount,
        public array $lines,
        public string $ruleVersion,
    ) {}
}
