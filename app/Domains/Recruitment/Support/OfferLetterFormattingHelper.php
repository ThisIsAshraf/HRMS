<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Support;

use Carbon\CarbonImmutable;
use Throwable;

final class OfferLetterFormattingHelper
{
    /**
     * Exact vector SVG of the crimson rounded "NOOR STAFFING GROUP" header badge
     * from "BD Offer Letter - Aiatul Al-Amin Ador_2.pdf" encoded as a DomPDF-safe base64 SVG URI.
     */
    public static function defaultCrimsonBadgeDataUri(string $fillHex = '#980000'): string
    {
        $color = preg_match('/^#[0-9a-fA-F]{3,6}$/', trim($fillHex)) ? trim($fillHex) : '#980000';
        $svg = <<<SVG
<svg xmlns="http://www.w3.org/2000/svg" width="220" height="72" viewBox="0 0 220 72">
  <rect x="0" y="0" width="220" height="72" rx="6" ry="6" fill="{$color}"/>
  <!-- Geometric NOOR mark matching original header logo -->
  <path d="M32 42 L32 15 L56 38 L56 15" fill="none" stroke="#ffffff" stroke-width="5.2" stroke-linecap="square" stroke-linejoin="miter"/>
  <rect x="65" y="15" width="25" height="19" rx="5" ry="5" fill="none" stroke="#ffffff" stroke-width="5"/>
  <rect x="97" y="15" width="25" height="19" rx="5" ry="5" fill="none" stroke="#ffffff" stroke-width="5"/>
  <line x1="62" y1="41" x2="125" y2="41" stroke="#ffffff" stroke-width="4.8" stroke-linecap="square"/>
  <path d="M133 43 L133 15 L157 15 C163 15 166 18 166 23 C166 28 162 31 155 31 L136 31 M151 31 L168 43" fill="none" stroke="#ffffff" stroke-width="5" stroke-linecap="square" stroke-linejoin="miter"/>
  <text x="110" y="59" text-anchor="middle" fill="#ffffff" font-family="DejaVu Sans, Arial, Helvetica, sans-serif" font-size="12.5" font-weight="bold" letter-spacing="1.8">STAFFING GROUP</text>
</svg>
SVG;

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    public static function cleanPhone(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        if (preg_match('/^\+?\d+\.0+$/', $trimmed)) {
            $trimmed = preg_replace('/\.0+$/', '', $trimmed) ?? $trimmed;
        }

        if (preg_match('/^88(01\d{9})$/', $trimmed, $m)) {
            return '+88 ' . $m[1];
        }

        return $trimmed;
    }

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

    public static function formatSignatureDate(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return now('UTC')->format('M-d-Y');
        }

        if (preg_match('/^[A-Z][a-z]{2}-\d{2}-\d{4}$/', $trimmed)) {
            return $trimmed;
        }

        $cleaned = trim((string) preg_replace('/\s*\([A-Za-z0-9_\/+-]+\)\s*$/', '', $trimmed));

        try {
            return CarbonImmutable::parse($cleaned)->format('M-d-Y');
        } catch (Throwable) {
            return $trimmed;
        }
    }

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

    public static function formatMonthlyRate(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        $normalized = preg_replace('/(\d)\.0+(?!\d)/', '$1', $trimmed) ?? $trimmed;

        if (preg_match('/^\d+(\.\d+)?$/', $normalized)) {
            return 'USD ' . $normalized . '/month';
        }

        if (preg_match('/^([A-Z]{3})\s*(\d+(?:\.\d+)?)$/i', $normalized, $m)) {
            return strtoupper($m[1]) . ' ' . $m[2] . '/month';
        }

        return $normalized;
    }

    /**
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
