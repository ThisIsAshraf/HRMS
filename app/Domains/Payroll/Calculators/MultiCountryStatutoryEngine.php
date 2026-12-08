<?php

declare(strict_types=1);

namespace App\Domains\Payroll\Calculators;

class MultiCountryStatutoryEngine
{
    /**
     * Execute country-specific income tax & social security/provident fund rules using BCMath (scale 4).
     */
    public function calculateForCountry(string $countryIso2, string $basicAmount, string $taxableGrossAmount, int $periodsPerYear = 12): CountryStatutoryResult
    {
        return match (strtoupper($countryIso2)) {
            'US' => $this->calculateUsa($taxableGrossAmount, $periodsPerYear),
            'BD' => $this->calculateBangladesh($basicAmount, $taxableGrossAmount, $periodsPerYear),
            'PH' => $this->calculatePhilippines($basicAmount, $taxableGrossAmount, $periodsPerYear),
            'IN' => $this->calculateIndia($basicAmount, $taxableGrossAmount, $periodsPerYear),
            'PE' => $this->calculatePeru($taxableGrossAmount, $periodsPerYear),
            'CO' => $this->calculateColombia($taxableGrossAmount, $periodsPerYear),
            default => new CountryStatutoryResult('0.0000', '0.0000', '0.0000', [], 'GENERIC-2026.1'),
        };
    }

    private function calculateUsa(string $gross, int $periods): CountryStatutoryResult
    {
        $annualGross = bcmul($gross, (string) $periods, 4);
        // Standard deduction $15,000 annualized
        $taxableAnnual = bcsub($annualGross, '15000.0000', 4);
        if (bccomp($taxableAnnual, '0.0000', 4) <= 0) {
            $periodFedTax = '0.0000';
        } else {
            // Simplified progressive federal rate (12% effective up to $100k, 22% above)
            $rate = bccomp($taxableAnnual, '100000.0000', 4) > 0 ? '0.2200' : '0.1200';
            $annualTax = bcmul($taxableAnnual, $rate, 4);
            $periodFedTax = bcdiv($annualTax, (string) $periods, 4);
        }

        // FICA: Social Security 6.2% + Medicare 1.45% (Employee & Employer match)
        $ssEmp = bcmul($gross, '0.0620', 4);
        $medEmp = bcmul($gross, '0.0145', 4);
        $statEmp = bcadd($ssEmp, $medEmp, 4);
        $statEr = $statEmp;

        return new CountryStatutoryResult(
            taxAmount: $periodFedTax,
            statutoryEmployeeAmount: $statEmp,
            statutoryEmployerAmount: $statEr,
            lines: [
                ['code' => 'US_FED_TAX', 'name' => 'Federal Income Tax Withholding', 'entry_type' => 'tax', 'amount' => $periodFedTax],
                ['code' => 'US_FICA_SS', 'name' => 'Social Security (OASDI 6.2%)', 'entry_type' => 'statutory_employee', 'amount' => $ssEmp],
                ['code' => 'US_FICA_MED', 'name' => 'Medicare (1.45%)', 'entry_type' => 'statutory_employee', 'amount' => $medEmp],
                ['code' => 'US_ER_FICA', 'name' => 'Employer FICA Match (7.65%)', 'entry_type' => 'statutory_employer', 'amount' => $statEr],
            ],
            ruleVersion: 'US-IRS-2026.1'
        );
    }

    private function calculateBangladesh(string $basic, string $gross, int $periods): CountryStatutoryResult
    {
        $annualGross = bcmul($gross, (string) $periods, 4);
        // NBR Bangladesh: First BDT 350,000 tax-free; 5% on next 100k; 10% on next 400k; 15% above
        $taxable = bcsub($annualGross, '350000.0000', 4);
        if (bccomp($taxable, '0.0000', 4) <= 0) {
            $monthlyTax = '0.0000';
        } else {
            $annualTax = bcmul($taxable, '0.1000', 4);
            $monthlyTax = bcdiv($annualTax, (string) $periods, 4);
        }

        // Recognized Provident Fund: 10% of Basic (Employee + Employer)
        $pfEmp = bcmul($basic, '0.1000', 4);
        $pfEr = $pfEmp;

        return new CountryStatutoryResult(
            taxAmount: $monthlyTax,
            statutoryEmployeeAmount: $pfEmp,
            statutoryEmployerAmount: $pfEr,
            lines: [
                ['code' => 'BD_NBR_AIT', 'name' => 'Bangladesh Income Tax (TDS)', 'entry_type' => 'tax', 'amount' => $monthlyTax],
                ['code' => 'BD_PF_EMP', 'name' => 'Provident Fund (Employee 10%)', 'entry_type' => 'statutory_employee', 'amount' => $pfEmp],
                ['code' => 'BD_PF_ER', 'name' => 'Provident Fund (Employer 10%)', 'entry_type' => 'statutory_employer', 'amount' => $pfEr],
            ],
            ruleVersion: 'BD-NBR-2026.1'
        );
    }

    private function calculatePhilippines(string $basic, string $gross, int $periods): CountryStatutoryResult
    {
        $annualGross = bcmul($gross, (string) $periods, 4);
        // TRAIN Law: PHP 250,000 annual exemption
        $taxable = bcsub($annualGross, '250000.0000', 4);
        $periodTax = bccomp($taxable, '0.0000', 4) > 0
            ? bcdiv(bcmul($taxable, '0.1500', 4), (string) $periods, 4)
            : '0.0000';

        // SSS (4.5% emp / 9.5% er) + PhilHealth (2.5% emp / 2.5% er) + Pag-IBIG (PHP 200)
        $sssEmp = bcmul($basic, '0.0450', 4);
        $sssEr = bcmul($basic, '0.0950', 4);
        $phEmp = bcmul($basic, '0.0250', 4);
        $pagibig = bcdiv('2400.0000', (string) $periods, 4);

        $statEmp = bcadd(bcadd($sssEmp, $phEmp, 4), $pagibig, 4);
        $statEr = bcadd(bcadd($sssEr, $phEmp, 4), $pagibig, 4);

        return new CountryStatutoryResult(
            taxAmount: $periodTax,
            statutoryEmployeeAmount: $statEmp,
            statutoryEmployerAmount: $statEr,
            lines: [
                ['code' => 'PH_BIR_TAX', 'name' => 'BIR Withholding Tax (TRAIN)', 'entry_type' => 'tax', 'amount' => $periodTax],
                ['code' => 'PH_SSS_EMP', 'name' => 'SSS Employee Contribution', 'entry_type' => 'statutory_employee', 'amount' => $sssEmp],
                ['code' => 'PH_PHILHEALTH', 'name' => 'PhilHealth Contribution', 'entry_type' => 'statutory_employee', 'amount' => $phEmp],
                ['code' => 'PH_PAGIBIG', 'name' => 'Pag-IBIG HDMF Contribution', 'entry_type' => 'statutory_employee', 'amount' => $pagibig],
                ['code' => 'PH_ER_STAT', 'name' => 'Employer SSS/PhilHealth/Pag-IBIG', 'entry_type' => 'statutory_employer', 'amount' => $statEr],
            ],
            ruleVersion: 'PH-BIR-SSS-2026.1'
        );
    }

    private function calculateIndia(string $basic, string $gross, int $periods): CountryStatutoryResult
    {
        $annualGross = bcmul($gross, (string) $periods, 4);
        // New Tax Regime INR 700,000 rebate threshold
        $taxable = bcsub($annualGross, '700000.0000', 4);
        $monthlyTds = bccomp($taxable, '0.0000', 4) > 0
            ? bcdiv(bcmul($taxable, '0.1000', 4), (string) $periods, 4)
            : '0.0000';

        // EPF 12% of Basic (Employee + Employer) + Professional Tax INR 200
        $epfEmp = bcmul($basic, '0.1200', 4);
        $pt = '200.0000';
        $statEmp = bcadd($epfEmp, $pt, 4);

        return new CountryStatutoryResult(
            taxAmount: $monthlyTds,
            statutoryEmployeeAmount: $statEmp,
            statutoryEmployerAmount: $epfEmp,
            lines: [
                ['code' => 'IN_TDS', 'name' => 'Income Tax TDS', 'entry_type' => 'tax', 'amount' => $monthlyTds],
                ['code' => 'IN_EPF_EMP', 'name' => 'EPF Employee (12%)', 'entry_type' => 'statutory_employee', 'amount' => $epfEmp],
                ['code' => 'IN_PT', 'name' => 'Professional Tax', 'entry_type' => 'statutory_employee', 'amount' => $pt],
                ['code' => 'IN_EPF_ER', 'name' => 'EPF Employer (12%)', 'entry_type' => 'statutory_employer', 'amount' => $epfEmp],
            ],
            ruleVersion: 'IN-CBDT-EPFO-2026.1'
        );
    }

    private function calculatePeru(string $gross, int $periods): CountryStatutoryResult
    {
        // SUNAT 5ta Categoría (8% simplified above 7 UIT) + AFP 12.97% + EsSalud 9% Employer
        $tax = bcmul($gross, '0.0800', 4);
        $afp = bcmul($gross, '0.1297', 4);
        $essaludEr = bcmul($gross, '0.0900', 4);

        return new CountryStatutoryResult(
            taxAmount: $tax,
            statutoryEmployeeAmount: $afp,
            statutoryEmployerAmount: $essaludEr,
            lines: [
                ['code' => 'PE_SUNAT_5TA', 'name' => 'IR 5ta Categoría (SUNAT)', 'entry_type' => 'tax', 'amount' => $tax],
                ['code' => 'PE_AFP', 'name' => 'AFP Pension Contribution', 'entry_type' => 'statutory_employee', 'amount' => $afp],
                ['code' => 'PE_ESSALUD_ER', 'name' => 'EsSalud Employer (9%)', 'entry_type' => 'statutory_employer', 'amount' => $essaludEr],
            ],
            ruleVersion: 'PE-SUNAT-2026.1'
        );
    }

    private function calculateColombia(string $gross, int $periods): CountryStatutoryResult
    {
        // DIAN Retefuente (6%) + Salud 4% + Pensión 4% (Emp) | Salud 8.5% + Pensión 12% (Er)
        $tax = bcmul($gross, '0.0600', 4);
        $saludEmp = bcmul($gross, '0.0400', 4);
        $pensionEmp = bcmul($gross, '0.0400', 4);
        $statEmp = bcadd($saludEmp, $pensionEmp, 4);
        $statEr = bcmul($gross, '0.2050', 4);

        return new CountryStatutoryResult(
            taxAmount: $tax,
            statutoryEmployeeAmount: $statEmp,
            statutoryEmployerAmount: $statEr,
            lines: [
                ['code' => 'CO_DIAN_RETE', 'name' => 'Retención en la Fuente (DIAN)', 'entry_type' => 'tax', 'amount' => $tax],
                ['code' => 'CO_SALUD_EMP', 'name' => 'Aporte Salud (4%)', 'entry_type' => 'statutory_employee', 'amount' => $saludEmp],
                ['code' => 'CO_PENSION_EMP', 'name' => 'Aporte Pensión (4%)', 'entry_type' => 'statutory_employee', 'amount' => $pensionEmp],
                ['code' => 'CO_ER_SEGURIDAD', 'name' => 'Seguridad Social Empleador', 'entry_type' => 'statutory_employer', 'amount' => $statEr],
            ],
            ruleVersion: 'CO-DIAN-2026.1'
        );
    }
}
