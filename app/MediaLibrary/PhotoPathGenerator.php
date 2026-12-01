<?php

namespace App\MediaLibrary;

use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\PathGenerator\PathGenerator;

/**
 * Stores every file under a random UUID folder instead of a sequential id, so
 * the address of an image (for example in a client gallery) cannot be guessed.
 */
class PhotoPathGenerator implements PathGenerator
{
    public function getPath(Media $media): string
    {
        return 'photos/'.($media->uuid ?: $media->getKey()).'/';
    }

    public function getPathForConversions(Media $media): string
    {
        return $this->getPath($media).'conversions/';
    }

    public function getPathForResponsiveImages(Media $media): string
    {
        return $this->getPath($media).'responsive-images/';
    }
}
