<?php

use App\Providers\AppServiceProvider;

/**
 * Apply the settings, boot the application provider again and report the disk
 * that the media library now stores images on.
 *
 * @param  array<string, mixed>  $settings
 */
function mediaDiskAfterBoot(array $settings): string
{
    config($settings);

    (new AppServiceProvider(app()))->boot();

    return config('media-library.disk_name');
}

test('images follow the default disk when it is a bucket, as on Laravel Cloud', function () {
    expect(mediaDiskAfterBoot([
        'portfolio.media.disk' => null,
        'media-library.disk_name' => 's3',
        'filesystems.default' => 'photos-bucket',
        'filesystems.disks.photos-bucket' => ['driver' => 's3', 'bucket' => 'photos'],
    ]))->toBe('photos-bucket');
});

test('images use the s3 disk from .env while the default disk is local', function () {
    expect(mediaDiskAfterBoot([
        'portfolio.media.disk' => null,
        'media-library.disk_name' => 's3',
        'filesystems.default' => 'local',
    ]))->toBe('s3');
});

test('a disk named in MEDIA_DISK always wins', function () {
    expect(mediaDiskAfterBoot([
        'portfolio.media.disk' => 'archive',
        'media-library.disk_name' => 'archive',
        'filesystems.default' => 'photos-bucket',
        'filesystems.disks.photos-bucket' => ['driver' => 's3', 'bucket' => 'photos'],
    ]))->toBe('archive');
});
