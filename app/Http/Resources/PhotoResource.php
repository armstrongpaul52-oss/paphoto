<?php

namespace App\Http\Resources;

use App\Models\Photo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Photo
 */
class PhotoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sku' => $this->sku,
            'title' => $this->title,
            'description' => $this->description,
            'gallery_id' => $this->gallery_id,
            'gallery' => $this->whenLoaded('gallery', fn () => [
                'id' => $this->gallery->id,
                'name' => $this->gallery->name,
                'slug' => $this->gallery->slug,
            ]),
            'taken_at' => $this->taken_at?->toIso8601String(),
            'width' => $this->width,
            'height' => $this->height,
            'url' => route('galleries.show', $this->gallery_id),
            'thumb_url' => $this->thumbUrl(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
