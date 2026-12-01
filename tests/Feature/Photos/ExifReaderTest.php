<?php

use App\Support\ExifReader;
use Carbon\CarbonImmutable;

beforeEach(function () {
    if (! function_exists('exif_read_data')) {
        $this->markTestSkipped('The PHP exif extension is not installed.');
    }

    $this->path = tempnam(sys_get_temp_dir(), 'exif-test-');
});

afterEach(function () {
    if (is_file($this->path)) {
        unlink($this->path);
    }
});

test('the capture date and camera settings are read from an image', function () {
    file_put_contents($this->path, jpegWithExif());

    $exif = (new ExifReader)->read($this->path);

    expect($exif->takenAt)->toBeInstanceOf(CarbonImmutable::class)
        ->and($exif->takenAt->format('Y-m-d H:i:s'))->toBe('2024-03-12 08:30:00')
        ->and($exif->orientation)->toBe(1)
        ->and($exif->details)->toMatchArray([
            'camera' => 'Canon EOS R5',
            'focal_length' => 400.0,
            'aperture' => 7.1,
            'exposure_time' => 0.004,
            'iso' => 800,
        ])
        ->and($exif->details['lens'])->toBe('RF100-500mm F4.5-7.1 L IS USM');
});

test('the make is not repeated when the model already starts with it', function () {
    file_put_contents($this->path, jpegWithExif(['make' => 'Nikon', 'model' => 'NIKON Z 9']));

    expect((new ExifReader)->read($this->path)->details['camera'])->toBe('NIKON Z 9');

    file_put_contents($this->path, jpegWithExif(['make' => 'SONY', 'model' => 'ILCE-7M4']));

    expect((new ExifReader)->read($this->path)->details['camera'])->toBe('SONY ILCE-7M4');
});

test('the orientation of the camera is reported', function () {
    file_put_contents($this->path, jpegWithExif(['orientation' => 6]));

    expect((new ExifReader)->read($this->path)->orientation)->toBe(6);
});

test('an unset capture date is ignored', function () {
    file_put_contents($this->path, jpegWithExif(['date' => '0000:00:00 00:00:00']));

    expect((new ExifReader)->read($this->path)->takenAt)->toBeNull();
});

test('an image without exif data gives an empty result', function () {
    $image = imagecreatetruecolor(40, 40);

    ob_start();
    imagejpeg($image);
    file_put_contents($this->path, ob_get_clean());

    $exif = (new ExifReader)->read($this->path);

    expect($exif->takenAt)->toBeNull()
        ->and($exif->details)->toBe([])
        ->and($exif->orientation)->toBe(1);
});

test('a file that is not an image gives an empty result instead of an error', function () {
    file_put_contents($this->path, 'this is not an image');

    $exif = (new ExifReader)->read($this->path);

    expect($exif->takenAt)->toBeNull()
        ->and($exif->details)->toBe([]);
});
