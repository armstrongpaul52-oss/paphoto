<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Throwable;

class ExifReader
{
    /**
     * Read the capture date, orientation and camera settings from an image file.
     *
     * Files without usable EXIF data (PNG, WebP, stripped JPEGs) return an empty result.
     */
    public function read(string $path): ExifData
    {
        $exif = $this->readRaw($path);

        if ($exif === []) {
            return new ExifData;
        }

        return new ExifData(
            takenAt: $this->takenAt($exif),
            orientation: (int) ($exif['Orientation'] ?? 1),
            details: $this->details($exif),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function readRaw(string $path): array
    {
        if (! function_exists('exif_read_data')) {
            return [];
        }

        try {
            $data = @exif_read_data($path, null, false, false);
        } catch (Throwable) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $exif
     */
    private function takenAt(array $exif): ?CarbonImmutable
    {
        foreach (['DateTimeOriginal', 'DateTimeDigitized', 'DateTime'] as $key) {
            $value = $exif[$key] ?? null;

            if (! is_string($value) || str_starts_with(trim($value), '0000')) {
                continue;
            }

            try {
                return CarbonImmutable::createFromFormat('Y:m:d H:i:s', trim($value), config('app.timezone'));
            } catch (Throwable) {
                continue;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $exif
     * @return array<string, string|int|float>
     */
    private function details(array $exif): array
    {
        $details = [
            'camera' => $this->camera($exif),
            'lens' => $this->cleanString($exif['LensModel'] ?? $exif['UndefinedTag:0xA434'] ?? null),
            'focal_length' => $this->rational($exif['FocalLength'] ?? null),
            'aperture' => $this->rational($exif['FNumber'] ?? null),
            'exposure_time' => $this->rational($exif['ExposureTime'] ?? null),
            'iso' => $this->iso($exif),
        ];

        return array_filter($details, fn (mixed $value): bool => $value !== null && $value !== '');
    }

    /**
     * @param  array<string, mixed>  $exif
     */
    private function camera(array $exif): ?string
    {
        $make = $this->cleanString($exif['Make'] ?? null);
        $model = $this->cleanString($exif['Model'] ?? null);

        if ($model === null) {
            return $make;
        }

        if ($make === null || str_starts_with(strtolower($model), strtolower($make))) {
            return $model;
        }

        return "{$make} {$model}";
    }

    /**
     * @param  array<string, mixed>  $exif
     */
    private function iso(array $exif): ?int
    {
        $value = $exif['ISOSpeedRatings'] ?? $exif['PhotographicSensitivity'] ?? null;

        if (is_array($value)) {
            $value = reset($value);
        }

        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * EXIF stores most numbers as fractions such as "28/10" or "1/250".
     */
    private function rational(mixed $value): ?float
    {
        if (is_string($value) && preg_match('#^(-?\d+)/(\d+)$#', trim($value), $matches) === 1) {
            return (int) $matches[2] === 0 ? null : (int) $matches[1] / (int) $matches[2];
        }

        return is_numeric($value) ? (float) $value : null;
    }

    private function cleanString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $clean = trim(str_replace("\0", '', mb_scrub($value)));

        return $clean === '' ? null : $clean;
    }
}
