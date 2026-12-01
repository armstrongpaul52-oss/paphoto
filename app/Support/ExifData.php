<?php

namespace App\Support;

use Carbon\CarbonImmutable;

final readonly class ExifData
{
    /**
     * @param  array<string, string|int|float>  $details  Camera, lens and exposure settings.
     */
    public function __construct(
        public ?CarbonImmutable $takenAt = null,
        public int $orientation = 1,
        public array $details = [],
    ) {}
}
