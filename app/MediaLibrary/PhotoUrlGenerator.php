<?php

namespace App\MediaLibrary;

use Illuminate\Filesystem\FilesystemAdapter;
use Spatie\MediaLibrary\Support\UrlGenerator\DefaultUrlGenerator;

/**
 * A private bucket, such as one created by Laravel Cloud, has no public address,
 * so its images are served through signed urls that expire. A bucket with a
 * public url (AWS_URL) is served with plain urls instead.
 *
 * Signing starts at the beginning of a window that is half as long as the life
 * of the url, so every page rendered in that window gets the identical url.
 * Livewire re-renders the gallery after every rating, and a url that changed
 * each time would make the browser download all the images again.
 */
class PhotoUrlGenerator extends DefaultUrlGenerator
{
    public function getUrl(): string
    {
        if (! $this->shouldSignUrls()) {
            return parent::getUrl();
        }

        $lifetime = max(60, (int) config('portfolio.media.url_lifetime') * 60);
        $window = intdiv($lifetime, 2);
        $start = intdiv(now()->getTimestamp(), $window) * $window;

        return $this->getTemporaryUrl(
            now()->setTimestamp($start + $lifetime),
            ['start_time' => $start],
        );
    }

    private function shouldSignUrls(): bool
    {
        $disk = $this->getDisk();

        if (! $disk instanceof FilesystemAdapter || ! $disk->providesTemporaryUrls()) {
            return false;
        }

        $forced = config('portfolio.media.signed_urls');

        if ($forced !== null) {
            return (bool) $forced;
        }

        $name = $this->getDiskName();

        return config("filesystems.disks.{$name}.driver") === 's3'
            && blank(config("filesystems.disks.{$name}.url"));
    }
}
