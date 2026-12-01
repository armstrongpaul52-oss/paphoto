<?php

namespace Database\Factories;

use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Photo>
 */
class PhotoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gallery_id' => Gallery::factory(),
            'sku' => fn (array $attributes): string => Gallery::query()->whereKey($attributes['gallery_id'])->firstOrFail()->issueSku(),
            'title' => Str::of(fake()->sentence(3))->rtrim('.')->title()->toString(),
            'description' => fake()->sentence(),
            'taken_at' => fake()->dateTimeBetween('-3 years', '-1 week'),
            'exif' => [
                'camera' => 'Canon EOS R5',
                'lens' => 'RF24-70mm F2.8 L IS USM',
                'focal_length' => 50.0,
                'aperture' => 2.8,
                'exposure_time' => 0.004,
                'iso' => 400,
            ],
            'width' => 3000,
            'height' => 2000,
            'views_count' => 0,
        ];
    }

    /**
     * Indicate that the photo has been viewed a number of times.
     */
    public function viewed(int $times): static
    {
        return $this->state(fn (array $attributes) => [
            'views_count' => $times,
        ]);
    }

    /**
     * Indicate that the photo has no camera information.
     */
    public function withoutExif(): static
    {
        return $this->state(fn (array $attributes) => [
            'taken_at' => null,
            'exif' => null,
        ]);
    }
}
