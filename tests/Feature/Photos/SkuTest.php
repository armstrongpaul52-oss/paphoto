<?php

use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

test('a sku is the gallery code followed by four digits', function () {
    $gallery = Gallery::factory()->create(['code' => 'WLD']);

    expect($gallery->issueSku())->toBe('WLD-0001')
        ->and($gallery->issueSku())->toBe('WLD-0002')
        ->and($gallery->issueSku())->toBe('WLD-0003');
});

test('every gallery counts on its own', function () {
    $people = Gallery::factory()->create(['code' => 'PEO']);
    $travel = Gallery::factory()->create(['code' => 'TRV']);

    expect($people->issueSku())->toBe('PEO-0001')
        ->and($travel->issueSku())->toBe('TRV-0001')
        ->and($people->issueSku())->toBe('PEO-0002');
});

test('a sku is never used again after its image is deleted', function () {
    $gallery = Gallery::factory()->create(['code' => 'WLD']);

    $first = Photo::factory()->for($gallery)->create();
    $second = Photo::factory()->for($gallery)->create();

    expect($first->sku)->toBe('WLD-0001')
        ->and($second->sku)->toBe('WLD-0002');

    $second->delete();

    expect(Photo::factory()->for($gallery)->create()->sku)->toBe('WLD-0003');
});

test('the sku of an image is unique across the site', function () {
    $gallery = Gallery::factory()->create(['code' => 'WLD']);
    $photo = Photo::factory()->for($gallery)->create();

    expect(fn () => Photo::factory()->for($gallery)->create(['sku' => $photo->sku]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('a gallery stops issuing skus after 9999 images', function () {
    $gallery = Gallery::factory()->create(['code' => 'WLD']);
    $gallery->forceFill(['sku_sequence' => Gallery::MAX_SKU_SEQUENCE - 1])->save();

    expect($gallery->issueSku())->toBe('WLD-9999');

    expect(fn () => $gallery->issueSku())->toThrow(ValidationException::class);
});

test('the counter of the gallery model stays in step', function () {
    $gallery = Gallery::factory()->create(['code' => 'WLD']);

    $gallery->issueSku();
    $gallery->issueSku();

    expect($gallery->sku_sequence)->toBe(2)
        ->and($gallery->fresh()->sku_sequence)->toBe(2);
});
