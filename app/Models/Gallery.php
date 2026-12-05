<?php

namespace App\Models;

use Database\Factories\GalleryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string $code
 * @property string|null $description
 * @property string|null $password
 * @property bool $allow_downloads
 * @property int $sku_sequence
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read int|null $photos_count
 * @property-read Photo|null $coverPhoto
 */
#[Fillable(['name', 'slug', 'code', 'description', 'password', 'allow_downloads', 'sort_order'])]
#[Hidden(['password'])]
class Gallery extends Model
{
    /** @use HasFactory<GalleryFactory> */
    use HasFactory;

    /**
     * The highest number a SKU can carry (SKUs end in four digits).
     */
    public const MAX_SKU_SEQUENCE = 9999;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'allow_downloads' => 'boolean',
            'sku_sequence' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    /**
     * Get the column used for route model binding.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    /**
     * @return HasMany<Photo, $this>
     */
    public function photos(): HasMany
    {
        return $this->hasMany(Photo::class);
    }

    /**
     * The most recently added photo, used as the gallery cover.
     *
     * @return HasOne<Photo, $this>
     */
    public function coverPhoto(): HasOne
    {
        return $this->hasOne(Photo::class)->latestOfMany();
    }

    /**
     * Galleries that are shown in the site navigation and on the home page.
     * Password protected (client) galleries are never listed.
     *
     * @param  Builder<Gallery>  $query
     */
    #[Scope]
    protected function listed(Builder $query): void
    {
        $query->whereNull('password');
    }

    /**
     * @param  Builder<Gallery>  $query
     */
    #[Scope]
    protected function ordered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('name');
    }

    /**
     * A URL slug for a new gallery that no other gallery uses yet.
     */
    public static function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'gallery';
        $slug = $base;
        $suffix = 2;

        while (static::query()->where('slug', $slug)->exists()) {
            $slug = "{$base}-{$suffix}";
            $suffix++;
        }

        return $slug;
    }

    /**
     * Whether visitors must enter a password to view this gallery.
     */
    public function isProtected(): bool
    {
        return filled($this->password);
    }

    /**
     * Issue the next SKU for this gallery: the gallery code followed by four digits.
     *
     * The counter only ever moves forward, so a SKU is never reused, even after
     * a photo has been deleted. The row is locked so that parallel uploads can
     * never be handed the same number.
     *
     * @throws ValidationException
     */
    public function issueSku(): string
    {
        return DB::transaction(function (): string {
            $gallery = static::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            $next = $gallery->sku_sequence + 1;

            if ($next > self::MAX_SKU_SEQUENCE) {
                throw ValidationException::withMessages([
                    'gallery' => __('The :gallery gallery has used all of its available SKUs.', ['gallery' => $gallery->name]),
                ]);
            }

            $gallery->forceFill(['sku_sequence' => $next])->save();

            $this->sku_sequence = $next;
            $this->syncOriginalAttribute('sku_sequence');

            return sprintf('%s-%04d', $gallery->code, $next);
        });
    }
}
