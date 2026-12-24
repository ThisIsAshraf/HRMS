<?php

declare(strict_types=1);

namespace App\Domains\Organization\Services;

use App\Domains\EmployeeCore\Services\EmployeePhotoStorageService;
use Throwable;

class OrgChartPhotoEncoder
{
    /** @var array<string, ?string> */
    private array $cache = [];

    public function __construct(
        private readonly EmployeePhotoStorageService $photoStorage,
    ) {}

    /**
     * Resolve and encode an employee photo into a square center-cropped JPEG data URI
     * guaranteed to render reliably in DomPDF (including WebP, AVIF, PNG, GIF, and EXIF-rotated JPEGs).
     */
    public function toPdfDataUri(?string $rawPhotoPath, int $size = 128): ?string
    {
        if ($rawPhotoPath === null || trim($rawPhotoPath) === '') {
            return null;
        }

        $resolved = $this->photoStorage->resolveFile($rawPhotoPath);
        if ($resolved === null || ! is_file($resolved['full_path'])) {
            return null;
        }

        $fullPath = $resolved['full_path'];
        $cacheKey = "{$fullPath}|{$size}|{$resolved['version']}";
        if (array_key_exists($cacheKey, $this->cache)) {
            return $this->cache[$cacheKey];
        }

        $bytes = @file_get_contents($fullPath);
        if ($bytes === false || $bytes === '') {
            return $this->cache[$cacheKey] = null;
        }

        $imgInfo = @getimagesizefromstring($bytes);
        $detectedMime = is_array($imgInfo) && isset($imgInfo['mime'])
            ? strtolower((string) $imgInfo['mime'])
            : '';

        $encoded = $this->encodeWithGd($fullPath, $bytes, $detectedMime, $size);
        if ($encoded !== null) {
            return $this->cache[$cacheKey] = $encoded;
        }

        $encodedImagick = $this->encodeWithImagick($bytes, $size);
        if ($encodedImagick !== null) {
            return $this->cache[$cacheKey] = $encodedImagick;
        }

        // Only pass raw bytes when DomPDF natively supports the MIME type (never raw WebP/AVIF)
        if (in_array($detectedMime, ['image/jpeg', 'image/png', 'image/gif'], true)) {
            return $this->cache[$cacheKey] = "data:{$detectedMime};base64," . base64_encode($bytes);
        }

        return $this->cache[$cacheKey] = null;
    }

    private function encodeWithGd(string $fullPath, string $bytes, string $mime, int $size): ?string
    {
        if (! extension_loaded('gd')) {
            return null;
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false && $mime === 'image/webp' && function_exists('imagecreatefromwebp')) {
            $src = @imagecreatefromwebp($fullPath);
        }
        if ($src === false && $mime === 'image/avif' && function_exists('imagecreatefromavif')) {
            $src = @imagecreatefromavif($fullPath);
        }
        if ($src === false) {
            return null;
        }

        // Respect phone portrait EXIF orientation on JPEGs
        if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
            $exif = @exif_read_data($fullPath);
            $orientation = is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
            $rotated = match ($orientation) {
                3 => @imagerotate($src, 180, 0),
                6 => @imagerotate($src, -90, 0),
                8 => @imagerotate($src, 90, 0),
                default => false,
            };
            if ($rotated !== false) {
                $src = $rotated;
            }
        }

        $w = imagesx($src);
        $h = imagesy($src);
        if ($w <= 0 || $h <= 0) {
            return null;
        }

        $cropSize = min($w, $h);
        $srcX = (int) round(($w - $cropSize) / 2);
        // Bias vertical crop slightly upward on tall portraits so heads/faces stay well framed
        $srcY = $h > $w ? (int) round(($h - $cropSize) * 0.25) : 0;

        $dst = imagecreatetruecolor($size, $size);
        if ($dst === false) {
            return null;
        }

        $white = imagecolorallocate($dst, 255, 255, 255);
        if ($white !== false) {
            imagefill($dst, 0, 0, $white);
        }
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $size, $size, $cropSize, $cropSize);

        $jpeg = false;
        ob_start();
        try {
            if (imagejpeg($dst, null, 86)) {
                $jpeg = ob_get_contents();
            }
        } finally {
            ob_end_clean();
        }

        unset($src, $dst);

        if (! is_string($jpeg) || $jpeg === '') {
            return null;
        }

        return 'data:image/jpeg;base64,' . base64_encode($jpeg);
    }

    private function encodeWithImagick(string $bytes, int $size): ?string
    {
        if (! class_exists(\Imagick::class)) {
            return null;
        }

        try {
            $im = new \Imagick();
            $im->readImageBlob($bytes);
            if (method_exists($im, 'autoOrient')) {
                $im->autoOrient();
            }
            $im->setImageBackgroundColor('white');
            $im->setImageAlphaChannel(\Imagick::ALPHACHANNEL_REMOVE);
            $im->cropThumbnailImage($size, $size);
            $im->setImageFormat('jpeg');
            $im->setImageCompressionQuality(86);
            $blob = $im->getImageBlob();
            $im->clear();

            return $blob !== '' ? 'data:image/jpeg;base64,' . base64_encode($blob) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
