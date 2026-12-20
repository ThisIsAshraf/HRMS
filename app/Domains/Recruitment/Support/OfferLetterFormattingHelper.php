<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Support;

use Carbon\CarbonImmutable;
use Throwable;

final class OfferLetterFormattingHelper
{
    /**
     * Clean float-corrupted phone strings (e.g. "8801982401992.00" -> "+88 01982401992")
     * while preserving already formatted numbers like "+88 01799589913".
     */
    public static function cleanPhone(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        // Strip trailing decimal zeros from Excel/numeric imports (e.g. 8801982401992.00)
        if (preg_match('/^\+?\d+\.0+$/', $trimmed)) {
            $trimmed = preg_replace('/\.0+$/', '', $trimmed) ?? $trimmed;
        }

        // Format bare 13-digit BD numbers starting with 8801 into "+88 01..."
        if (preg_match('/^88(01\d{9})$/', $trimmed, $m)) {
            return '+88 ' . $m[1];
        }

        return $trimmed;
    }

    /**
     * Remove accidental duplicate trailing postal code (e.g. "Dhaka-1230, 1230" -> "Dhaka-1230").
     */
    public static function cleanAddress(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^(.*?\b(\d{4,6}))\s*,\s*\2$/u', $trimmed, $m)) {
            return trim($m[1]);
        }

        return $trimmed;
    }

    /**
     * Format top-right offer date as MM/DD/YYYY (e.g. 11/05/2025) matching reference PDF.
     */
    public static function formatOfferHeaderDate(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return now('UTC')->format('m/d/Y');
        }

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $trimmed)) {
            return $trimmed;
        }

        try {
            return CarbonImmutable::parse($trimmed)->format('m/d/Y');
        } catch (Throwable) {
            return $trimmed;
        }
    }

    /**
     * Format signature line date as Mmm-DD-YYYY (e.g. Nov-05-2025) matching reference PDF.
     */
    public static function formatSignatureDate(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return now('UTC')->format('M-d-Y');
        }

        if (preg_match('/^[A-Z][a-z]{2}-\d{2}-\d{4}$/', $trimmed)) {
            return $trimmed;
        }

        // Strip trailing timezone labels like "(UTC)" if formatted by SystemSettingsService
        $cleaned = trim((string) preg_replace('/\s*\([A-Za-z0-9_\/+-]+\)\s*$/', '', $trimmed));

        try {
            return CarbonImmutable::parse($cleaned)->format('M-d-Y');
        } catch (Throwable) {
            return $trimmed;
        }
    }

    /**
     * Format raw ISO YYYY-MM-DD start dates into "Monday, November 10, 2025"
     * while preserving custom strings like "Monday, November 10, 2025 at 9:00 am EST (New York)".
     */
    public static function formatStartDate(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            try {
                return CarbonImmutable::parse($trimmed)->format('l, F j, Y');
            } catch (Throwable) {
                return $trimmed;
            }
        }

        return $trimmed;
    }

    /**
     * Normalize monthly rate string so "1000", "1000.00", "USD 1000.00/month", or "USD 350/month"
     * renders cleanly as "USD 350/month" (preserving cents only if non-zero).
     */
    public static function formatMonthlyRate(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        // Strip ".00" before "/month" or at end of number
        $normalized = preg_replace('/(\d)\.00(?=\b|\/)/', '$1', $trimmed) ?? $trimmed;

        if (preg_match('/^\d+(\.\d+)?$/', $normalized)) {
            return 'USD ' . $normalized . '/month';
        }

        if (preg_match('/^[A-Z]{3}\s*\d+(\.\d+)?$/i', $normalized)) {
            return strtoupper($normalized) . '/month';
        }

        return $normalized;
    }

    /**
     * Split "(a) Monthly Rate:" into ['num' => '(a)', 'title' => 'Monthly Rate:']
     * so clauses render with an exact hanging indent column.
     *
     * @return array{num:string,title:string}
     */
    public static function splitClauseLabel(string $label): array
    {
        $trimmed = trim($label);
        if (preg_match('/^(\([a-z]\))\s*(.*)$/i', $trimmed, $m)) {
            return [
                'num' => $m[1],
                'title' => $m[2],
            ];
        }

        return [
            'num' => '',
            'title' => $trimmed,
        ];
    }
}
