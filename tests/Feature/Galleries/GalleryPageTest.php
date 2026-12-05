<?php

use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

test('every image shows its title, description and exif data in the gallery', function () {
    $gallery = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);

    $photo = createPhoto([
        'title' => 'Heron at dawn',
        'description' => 'A grey heron waiting in the reeds.',
        'taken_at' => Carbon::parse('2024-03-12 08:30:00'),
        'exif' => [
            'camera' => 'Canon EOS R5',
            'lens' => 'RF100-500mm F4.5-7.1 L IS USM',
            'focal_length' => 400.0,
            'aperture' => 7.1,
            'exposure_time' => 0.004,
            'iso' => 800,
        ],
    ], $gallery);

    $this->get(route('galleries.show', $gallery))
        ->assertOk()
        ->assertSee('Heron at dawn')
        ->assertSee('A grey heron waiting in the reeds.')
        ->assertSee('12 Mar 2024')
        ->assertSee('Canon EOS R5')
        ->assertSee('RF100-500mm F4.5-7.1 L IS USM')
        ->assertSee('400 mm')
        ->assertSee('f/7.1')
        ->assertSee('1/250 s')
        ->assertSee('ISO 800')
        ->assertSee($photo->sku);
});

test('the gallery page is titled after the gallery', function () {
    $gallery = Gallery::factory()->create(['name' => 'Travel']);

    $this->get(route('galleries.show', $gallery))
        ->assertOk()
        ->assertSeeInOrder(['<title>', 'Travel - Paul Armstrong Photography', '</title>'], false);
});

test('only the images of the gallery are shown', function () {
    $gallery = Gallery::factory()->create();

    createPhoto(['title' => 'Inside the gallery'], $gallery);
    createPhoto(['title' => 'Somewhere else']);

    $this->get(route('galleries.show', $gallery))
        ->assertSee('Inside the gallery')
        ->assertDontSee('Somewhere else');
});

test('an empty gallery explains that new images are coming', function () {
    $gallery = Gallery::factory()->create();

    $this->get(route('galleries.show', $gallery))
        ->assertOk()
        ->assertSee('No images here yet');
});

test('an unknown gallery is not found', function () {
    $this->get('/galleries/does-not-exist')->assertNotFound();
});

test('the lightbox gets the size of the large image and the details of each photo', function () {
    $gallery = Gallery::factory()->create();

    $photo = createPhoto(['width' => 6000, 'height' => 4000], $gallery);

    $this->get(route('galleries.show', $gallery))
        ->assertSee('data-pswp-width="2400"', false)
        ->assertSee('data-pswp-height="1600"', false)
        ->assertSee('data-photo-id="'.$photo->id.'"', false)
        ->assertSee('data-pswp-caption', false);
});

test('downloads are off by default and the page carries a copyright message', function () {
    expect(config('portfolio.downloads.enabled'))->toBeFalse();

    $gallery = Gallery::factory()->create();
    $photo = createPhoto([], $gallery);

    $response = $this->get(route('galleries.show', $gallery))
        ->assertOk()
        ->assertSee('data-protect-images', false)
        ->assertSee('data-copyright-message="© '.now()->year.' Paul Armstrong Photography. All rights reserved.', false)
        ->assertSee('draggable="false"', false)
        ->assertSee('data-pswp-src="', false)
        ->assertSee('downloads: false', false);

    expect($response->getContent())
        ->toContain('href="#"')
        ->not->toContain('href="'.e($photo->largeUrl()).'"');
});

test('the full size image is linked and the lightbox can download it when downloads are enabled', function () {
    config(['portfolio.downloads.enabled' => true]);

    $gallery = Gallery::factory()->create();
    $photo = createPhoto([], $gallery);

    $this->get(route('galleries.show', $gallery))
        ->assertOk()
        ->assertDontSee('data-protect-images', false)
        ->assertDontSee('data-copyright-message', false)
        ->assertSee('href="'.e($photo->largeUrl()).'"', false)
        ->assertSee('downloads: true', false);
});

test('the grid loads more images when asked', function () {
    $gallery = Gallery::factory()->create();

    Photo::factory()->for($gallery)->count(25)->create();
    $oldest = $gallery->photos()->oldest('id')->first();

    Livewire::test('photo-grid', ['gallery' => $gallery])
        ->assertSee('Load more')
        ->assertDontSee('photo-'.$oldest->id.'"', false)
        ->call('loadMore')
        ->assertSee('photo-'.$oldest->id, false)
        ->assertDontSee('Load more');
});
