<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Calculators;

interface CountryPayrollCalculatorInterface
{
    public function countryIso2(): string;

    public function calculate(string $basicAmount, string $taxableGrossAmount, int $periodsPerYear): CountryStatutoryResult;
}
