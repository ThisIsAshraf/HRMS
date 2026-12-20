<?php

declare(strict_types=1);

namespace App\Domains\Recruitment\Support;

use Carbon\CarbonImmutable;
use Throwable;

final class OfferLetterFormattingHelper
{
    /**
     * Resolve an uploaded logo file on disk into a DomPDF-safe base64 data URI
     * so DomPDF renders the exact PNG/JPEG/WebP image without path or chroot issues.
     */
    public static function fileToDataUri(string $absolutePath): string
    {
        if ($absolutePath === '' || ! is_file($absolutePath) || ! is_readable($absolutePath)) {
            return '';
        }

        $raw = @file_get_contents($absolutePath);
        if ($raw === false || $raw === '') {
            return '';
        }

        $ext = strtolower(pathinfo($absolutePath, PATHINFO_EXTENSION));
        $mime = match ($ext) {
            'jpg', 'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            'svg' => 'image/svg+xml',
            default => 'image/png',
        };

        return 'data:' . $mime . ';base64,' . base64_encode($raw);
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

        // Avoid rendering bare "USD 0/month" if a record was stored with an empty/zero artifact
        if (preg_match('/^(?:USD\s*)?0(?:\.0+)?(?:\/month)?$/i', $normalized)) {
            return '';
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
