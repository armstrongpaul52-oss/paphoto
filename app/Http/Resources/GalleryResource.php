<?php

namespace App\Http\Resources;

use App\Models\Gallery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A gallery as the API shows it. The password itself is never part of it,
 * only whether the gallery is protected.
 *
 * @mixin Gallery
 */
class GalleryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'code' => $this->code,
            'description' => $this->description,
            'protected' => $this->isProtected(),
            'allow_downloads' => $this->allow_downloads,
            'photos_count' => (int) ($this->photos_count ?? $this->photos()->count()),
            'url' => route('galleries.show', $this->resource),
        ];
    }
}
