<?php

namespace App\Models;

use Database\Factories\PhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property int $id
 * @property int $gallery_id
 * @property string $sku
 * @property string $title
 * @property string|null $description
 * @property Carbon|null $taken_at
 * @property array<string, mixed>|null $exif
 * @property int|null $width
 * @property int|null $height
 * @property int $views_count
 * @property Carbon|null $announced_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Gallery $gallery
 * @property-read float|null $ratings_avg_stars
 * @property-read int|null $ratings_count
 */
#[Fillable(['gallery_id', 'title', 'description', 'taken_at', 'exif', 'width', 'height'])]
class Photo extends Model implements HasMedia
{
    /** @use HasFactory<PhotoFactory> */
    use HasFactory;

    use InteractsWithMedia;

    /**
     * The media collection that holds the uploaded image.
     */
    public const COLLECTION = 'photo';

    /**
     * The longest side, in pixels, of the grid thumbnail and of the lightbox image.
     */
    public const THUMB_SIZE = 1000;

    public const LARGE_SIZE = 2400;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'taken_at' => 'datetime',
            'exif' => 'array',
            'width' => 'integer',
            'height' => 'integer',
            'views_count' => 'integer',
            'announced_at' => 'datetime',
        ];
    }

    /**
     * The images as the admin list shows them: filtered by gallery and search term, and sorted.
     *
     * @param  Builder<Photo>  $query
     */
    #[Scope]
    protected function adminList(Builder $query, string $search = '', string $galleryId = '', string $sort = 'newest'): void
    {
        $query->withAvg('ratings', 'stars')->withCount('ratings');

        if ($galleryId !== '') {
            $query->where('gallery_id', (int) $galleryId);
        }

        if (filled($search)) {
            $term = '%'.trim($search).'%';

            $query->where(fn (Builder $inner) => $inner->where('title', 'like', $term)->orWhere('sku', 'like', $term));
        }

        match ($sort) {
            'oldest' => $query->orderBy('id'),
            'views' => $query->orderByDesc('views_count')->orderByDesc('id'),
            'rating' => $query->orderByDesc('ratings_avg_stars')->orderByDesc('ratings_count')->orderByDesc('id'),
            'title' => $query->orderBy('title')->orderBy('id'),
            'sku' => $query->orderBy('sku')->orderBy('id'),
            default => $query->orderByDesc('id'),
        };
    }

    /**
     * @return BelongsTo<Gallery, $this>
     */
    public function gallery(): BelongsTo
    {
        return $this->belongsTo(Gallery::class);
    }

    /**
     * @return HasMany<Rating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(Rating::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'favorites')->withTimestamps();
    }

    /**
     * @return HasMany<VisitorFavorite, $this>
     */
    public function visitorFavorites(): HasMany
    {
        return $this->hasMany(VisitorFavorite::class);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection(self::COLLECTION)
            ->singleFile()
            ->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')
            ->performOnCollections(self::COLLECTION)
            ->nonOptimized()
            ->nonQueued()
            ->fit(Fit::Max, self::THUMB_SIZE, self::THUMB_SIZE)
            ->format('webp')
            ->quality(80);

        $this->addMediaConversion('large')
            ->performOnCollections(self::COLLECTION)
            ->nonOptimized()
            ->nonQueued()
            ->fit(Fit::Max, self::LARGE_SIZE, self::LARGE_SIZE)
            ->format('webp')
            ->quality(85);
    }

    public function thumbUrl(): string
    {
        return $this->getFirstMediaUrl(self::COLLECTION, 'thumb');
    }

    public function largeUrl(): string
    {
        return $this->getFirstMediaUrl(self::COLLECTION, 'large');
    }

    /**
     * The pixel size of the large version of the image, which the lightbox needs
     * to zoom correctly. The original is scaled down to fit within LARGE_SIZE.
     *
     * @return array{0: int, 1: int}
     */
    public function largeDimensions(): array
    {
        $width = $this->width ?: 3;
        $height = $this->height ?: 2;
        $scale = min(1, self::LARGE_SIZE / max($width, $height));

        return [(int) round($width * $scale), (int) round($height * $scale)];
    }

    /**
     * The CSS aspect ratio of the image, used to reserve space before it loads.
     */
    public function aspectRatio(): string
    {
        return $this->width && $this->height
            ? "{$this->width} / {$this->height}"
            : '3 / 2';
    }

    /**
     * The date taken, camera and exposure details that are shown with the image.
     *
     * @return array<string, string>
     */
    public function exifDetails(): array
    {
        $exif = $this->exif ?? [];
        $details = [];

        if ($this->taken_at !== null) {
            $details[__('Date')] = $this->taken_at->format('j M Y');
        }

        if (filled($exif['camera'] ?? null)) {
            $details[__('Camera')] = (string) $exif['camera'];
        }

        if (filled($exif['lens'] ?? null)) {
            $details[__('Lens')] = (string) $exif['lens'];
        }

        if (isset($exif['focal_length'])) {
            $details[__('Focal length')] = $this->trimNumber((float) $exif['focal_length']).' mm';
        }

        if (isset($exif['aperture'])) {
            $details[__('Aperture')] = 'f/'.$this->trimNumber((float) $exif['aperture']);
        }

        if (isset($exif['exposure_time']) && (float) $exif['exposure_time'] > 0) {
            $details[__('Shutter')] = $this->formatShutterSpeed((float) $exif['exposure_time']);
        }

        if (isset($exif['iso'])) {
            $details[__('ISO')] = 'ISO '.$exif['iso'];
        }

        return $details;
    }

    /**
     * A compact single line of the exif details, for captions.
     */
    public function exifSummary(): string
    {
        return implode(' · ', $this->exifDetails());
    }

    /**
     * Show a shutter speed the way cameras do: 2.5 s, 1/250 s, or 0.4 s when the
     * exposure is not a clean fraction of a second.
     */
    private function formatShutterSpeed(float $seconds): string
    {
        if ($seconds >= 1) {
            return $this->trimNumber($seconds).' s';
        }

        $denominator = 1 / $seconds;
        $nearest = round($denominator);

        if ($nearest >= 1 && abs($denominator - $nearest) / $denominator < 0.02) {
            return '1/'.(int) $nearest.' s';
        }

        return $this->trimNumber($seconds, 2).' s';
    }

    private function trimNumber(float $value, int $decimals = 1): string
    {
        return rtrim(rtrim(number_format($value, $decimals, '.', ''), '0'), '.');
    }
}
