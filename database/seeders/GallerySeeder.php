<?php

namespace Database\Seeders;

use App\Models\Gallery;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class GallerySeeder extends Seeder
{
    /**
     * Seed the portfolio galleries.
     *
     * A gallery that already exists is left untouched, so names and
     * descriptions that were edited in the admin area are never overwritten.
     */
    public function run(): void
    {
        $galleries = [
            [
                'name' => 'People',
                'code' => 'PEO',
                'description' => 'Portraits and candid moments of people at work, at play and everywhere in between.',
            ],
            [
                'name' => 'Wildlife',
                'code' => 'WLD',
                'description' => 'Animals and birds in their natural habitat, from the garden to the wild.',
            ],
            [
                'name' => 'Travel',
                'code' => 'TRV',
                'description' => 'Places, landscapes and street scenes from around the world.',
            ],
        ];

        foreach ($galleries as $position => $gallery) {
            Gallery::query()->firstOrCreate(
                ['code' => $gallery['code']],
                [
                    'name' => $gallery['name'],
                    'slug' => Str::slug($gallery['name']),
                    'description' => $gallery['description'],
                    'sort_order' => $position + 1,
                ],
            );
        }
    }
}
