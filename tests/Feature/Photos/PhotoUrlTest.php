<?php

use App\Models\Photo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Point the media disk at an S3 compatible bucket, as Cloudflare R2 is. The AWS
 * SDK signs urls locally, so these tests never contact a bucket.
 */
function useBucket(?string $publicUrl = null): void
{
    config(['filesystems.disks.s3' => [
        'driver' => 's3',
        'key' => 'test-key',
        'secret' => 'test-secret',
        'region' => 'auto',
        'bucket' => 'portfolio',
        'url' => $publicUrl,
        'endpoint' => 'https://account.r2.cloudflarestorage.com',
        'use_path_style_endpoint' => false,
        'throw' => false,
    ]]);

    Storage::forgetDisk('s3');
}

test('images are served with signed, expiring urls while the bucket is private', function () {
    $photo = createPhoto();
    $uuid = $photo->getFirstMedia(Photo::COLLECTION)->uuid;

    useBucket();

    expect($photo->thumbUrl())
        ->toContain('portfolio')
        ->toContain("photos/{$uuid}/conversions/photo-thumb.webp")
        ->toContain('X-Amz-Signature=')
        ->toContain('X-Amz-Expires=')
        ->and($photo->largeUrl())
        ->toContain("photos/{$uuid}/conversions/photo-large.webp")
        ->toContain('X-Amz-Signature=');
});

test('signed urls stay valid for the configured time', function () {
    $photo = createPhoto();

    config(['portfolio.media.url_lifetime' => 30]);
    useBucket();

    parse_str((string) parse_url($photo->thumbUrl(), PHP_URL_QUERY), $query);

    expect((int) $query['X-Amz-Expires'])->toBe(30 * 60);
});

test('images are served with plain urls when the bucket has a public address', function () {
    $photo = createPhoto();
    $uuid = $photo->getFirstMedia(Photo::COLLECTION)->uuid;

    useBucket('https://images.example.com');

    expect($photo->thumbUrl())
        ->toBe("https://images.example.com/photos/{$uuid}/conversions/photo-thumb.webp");
});

test('images on a local disk are served with plain urls', function () {
    $photo = createPhoto();

    expect($photo->thumbUrl())
        ->not->toContain('X-Amz-Signature')
        ->toContain('conversions/photo-thumb.webp');
});

test('every image is stored in a folder with an unguessable name', function () {
    $first = createPhoto();
    $second = createPhoto();

    $firstFolder = $first->getFirstMedia(Photo::COLLECTION)->uuid;
    $secondFolder = $second->getFirstMedia(Photo::COLLECTION)->uuid;

    expect($firstFolder)->not->toBe($secondFolder)
        ->and(strlen($firstFolder))->toBe(36);

    Storage::disk('s3')->assertExists("photos/{$firstFolder}/photo.jpg");
});

test('a signed url does not change while its window lasts, so the browser can keep the image', function () {
    $photo = createPhoto();

    config(['portfolio.media.url_lifetime' => 120]);
    useBucket();

    $this->travelTo(CarbonImmutable::parse('2030-01-01 10:05:00', 'UTC'));
    $first = $photo->thumbUrl();

    $this->travelTo(CarbonImmutable::parse('2030-01-01 10:55:00', 'UTC'));
    expect($photo->thumbUrl())->toBe($first);

    $this->travelTo(CarbonImmutable::parse('2030-01-01 11:05:00', 'UTC'));
    expect($photo->thumbUrl())->not->toBe($first);
});

test('a signed url is always valid for at least half of the configured lifetime', function (string $now) {
    $photo = createPhoto();

    config(['portfolio.media.url_lifetime' => 120]);
    useBucket();

    $this->travelTo(CarbonImmutable::parse($now, 'UTC'));

    parse_str((string) parse_url($photo->thumbUrl(), PHP_URL_QUERY), $query);

    $signedAt = CarbonImmutable::createFromFormat('Ymd\THis\Z', $query['X-Amz-Date'], 'UTC');
    $remaining = $signedAt->getTimestamp() + (int) $query['X-Amz-Expires'] - now()->getTimestamp();

    expect($signedAt->getTimestamp())->toBeLessThanOrEqual(now()->getTimestamp())
        ->and($remaining)->toBeGreaterThanOrEqual(60 * 60)
        ->and($remaining)->toBeLessThanOrEqual(120 * 60);
})->with([
    'start of a window' => '2030-01-01 10:00:00',
    'middle of a window' => '2030-01-01 10:30:00',
    'end of a window' => '2030-01-01 10:59:59',
]);

test('signing can be forced on or off whatever the bucket address says', function () {
    $photo = createPhoto();

    config(['portfolio.media.signed_urls' => true]);
    useBucket('https://images.example.com');

    expect($photo->thumbUrl())->toContain('X-Amz-Signature=');

    config(['portfolio.media.signed_urls' => false]);
    useBucket();

    expect($photo->thumbUrl())->not->toContain('X-Amz-Signature=');
});
