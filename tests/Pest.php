<?php

use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind different classes or traits.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        // Images live on Cloudflare R2. The tests must never reach the real bucket,
        // so the media library disk is replaced by a fake one.
        Storage::fake('s3');

        config(['media-library.disk_name' => 's3']);
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

/**
 * Create a photo in a gallery together with a real (fake) image file and its conversions.
 *
 * @param  array<string, mixed>  $attributes
 */
function createPhoto(array $attributes = [], ?Gallery $gallery = null): Photo
{
    $gallery ??= Gallery::factory()->create();

    $photo = Photo::factory()->for($gallery)->create($attributes);

    $photo->addMedia(UploadedFile::fake()->image('photo.jpg', 600, 400))
        ->toMediaCollection(Photo::COLLECTION);

    return $photo->refresh();
}

/**
 * Build a small JPEG that carries camera data, the way a camera writes it.
 *
 * @param  array{make?: string, model?: string, orientation?: int, date?: string, exposure?: array{0: int, 1: int}, fnumber?: array{0: int, 1: int}, iso?: int, focal?: array{0: int, 1: int}, lens?: string, width?: int, height?: int}  $tags
 */
function jpegWithExif(array $tags = []): string
{
    $tags += [
        'make' => 'Canon',
        'model' => 'Canon EOS R5',
        'orientation' => 1,
        'date' => '2024:03:12 08:30:00',
        'exposure' => [1, 250],
        'fnumber' => [71, 10],
        'iso' => 800,
        'focal' => [400, 1],
        'lens' => 'RF100-500mm F4.5-7.1 L IS USM',
        'width' => 120,
        'height' => 80,
    ];

    $image = imagecreatetruecolor($tags['width'], $tags['height']);

    ob_start();
    imagejpeg($image);
    $jpeg = (string) ob_get_clean();

    $ascii = 2;
    $short = 3;
    $long = 4;
    $rational = 5;

    $writeIfd = function (array $entries, int $offset): string {
        $dataOffset = $offset + 2 + count($entries) * 12 + 4;
        $table = pack('v', count($entries));
        $data = '';

        foreach ($entries as [$tag, $type, $count, $value]) {
            if (strlen($value) <= 4) {
                $table .= pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");

                continue;
            }

            $table .= pack('vvVV', $tag, $type, $count, $dataOffset + strlen($data));
            $data .= $value.(strlen($value) % 2 === 1 ? "\0" : '');
        }

        return $table.pack('V', 0).$data;
    };

    $ifd0 = [
        [0x010F, $ascii, strlen($tags['make']) + 1, $tags['make']."\0"],
        [0x0110, $ascii, strlen($tags['model']) + 1, $tags['model']."\0"],
        [0x0112, $short, 1, pack('v', $tags['orientation'])],
        [0x8769, $long, 1, pack('V', 0)],
    ];

    $exifOffset = 8 + strlen($writeIfd($ifd0, 8));
    $ifd0[3][3] = pack('V', $exifOffset);

    $exifIfd = [
        [0x829A, $rational, 1, pack('VV', ...$tags['exposure'])],
        [0x829D, $rational, 1, pack('VV', ...$tags['fnumber'])],
        [0x8827, $short, 1, pack('v', $tags['iso'])],
        [0x9003, $ascii, strlen($tags['date']) + 1, $tags['date']."\0"],
        [0x920A, $rational, 1, pack('VV', ...$tags['focal'])],
        [0xA434, $ascii, strlen($tags['lens']) + 1, $tags['lens']."\0"],
    ];

    $tiff = 'II'.pack('v', 42).pack('V', 8).$writeIfd($ifd0, 8).$writeIfd($exifIfd, $exifOffset);
    $app1 = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
}
