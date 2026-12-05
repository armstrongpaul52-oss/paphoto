<?php

namespace Database\Factories;

use App\Models\Gallery;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Gallery>
 */
class GalleryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->word());

        return [
            'name' => $name,
            'slug' => Str::slug($name),
            'code' => Str::upper(fake()->unique()->lexify('???')),
            'description' => fake()->sentence(),
            'password' => null,
            'allow_downloads' => false,
            'sort_order' => 0,
        ];
    }

    /**
     * Indicate that visitors may download the images of the gallery.
     */
    public function downloadable(): static
    {
        return $this->state(fn (array $attributes) => [
            'allow_downloads' => true,
        ]);
    }

    /**
     * Indicate that the gallery is a password protected client gallery.
     */
    public function client(string $password = 'client-password'): static
    {
        return $this->state(fn (array $attributes) => [
            'password' => $password,
        ]);
    }
}
