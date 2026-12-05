<?php

use App\Actions\Photos\RatePhoto;
use App\Models\Gallery;
use App\Models\Photo;
use App\Models\Rating;
use App\Models\VisitorFavorite;
use App\Support\GalleryAccess;
use App\Support\Visitor;
use Flux\Flux;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Component;

new class extends Component {
    private const PAGE_SIZE = 24;

    /**
     * The gallery to browse. Without one, the grid shows the favourites of the signed-in visitor.
     */
    #[Locked]
    public ?Gallery $gallery = null;

    #[Locked]
    public bool $favoritesOnly = false;

    #[Locked]
    public int $perPage = self::PAGE_SIZE;

    public function mount(?Gallery $gallery = null, bool $favoritesOnly = false): void
    {
        $this->gallery = $gallery;
        $this->favoritesOnly = $favoritesOnly;
    }

    #[Computed]
    public function photos(): Collection
    {
        return $this->listedPhotos()
            ->with('media', 'gallery:id,allow_downloads')
            ->withAvg('ratings', 'stars')
            ->withCount('ratings')
            ->latest('id')
            ->limit($this->perPage)
            ->get();
    }

    #[Computed]
    public function total(): int
    {
        return $this->listedPhotos()->count();
    }

    /**
     * The stars the signed-in visitor gave, keyed by photo id.
     *
     * @return array<int, int>
     */
    #[Computed]
    public function ratings(): array
    {
        $owner = $this->ratingOwner();

        if ($owner === null) {
            return [];
        }

        return Rating::query()
            ->where($owner)
            ->whereIn('photo_id', $this->photos->modelKeys())
            ->pluck('stars', 'photo_id')
            ->all();
    }

    /**
     * @return list<int>
     */
    #[Computed]
    public function favoriteIds(): array
    {
        $user = Auth::user();

        if ($user !== null) {
            $ids = $user->favoritePhotos()
                ->whereIn('photos.id', $this->photos->modelKeys())
                ->pluck('photos.id');
        } else {
            $token = app(Visitor::class)->existingToken();

            $ids = $token === null
                ? collect()
                : VisitorFavorite::query()
                    ->where('visitor_token', $token)
                    ->whereIn('photo_id', $this->photos->modelKeys())
                    ->pluck('photo_id');
        }

        return $ids->map(fn (mixed $id): int => (int) $id)->all();
    }

    public function loadMore(): void
    {
        $this->perPage += self::PAGE_SIZE;
    }

    /**
     * Rate a photo, or remove the rating by choosing the same star again.
     *
     * @return array{rating?: int, favorite?: bool, average?: float|null, count?: int}
     */
    public function rate(int $photoId, int $stars, RatePhoto $ratePhoto): array
    {
        $user = Auth::user();
        $photo = $this->accessiblePhotos()->findOrFail($photoId);

        if ($this->withinRateLimit($user?->getKey() ?? $this->visitorKey())) {
            $ratePhoto->handle($user ?? app(Visitor::class)->token(), $photo, $stars);
        }

        return $this->stateFor($photo);
    }

    /**
     * @return array{rating?: int, favorite?: bool, average?: float|null, count?: int}
     */
    public function toggleFavorite(int $photoId): array
    {
        $user = Auth::user();
        $photo = $this->accessiblePhotos()->findOrFail($photoId);

        if (! $this->withinRateLimit($user?->getKey() ?? $this->visitorKey())) {
            return $this->stateFor($photo);
        }

        if ($user !== null) {
            $user->favoritePhotos()->toggle($photo->getKey());

            return $this->stateFor($photo);
        }

        $favorite = ['visitor_token' => app(Visitor::class)->token(), 'photo_id' => $photo->getKey()];

        if (VisitorFavorite::query()->where($favorite)->delete() === 0) {
            VisitorFavorite::query()->firstOrCreate($favorite);
        }

        return $this->stateFor($photo);
    }

    /**
     * Count a view when a visitor opens an image. An image is counted once per
     * session, and the owner's own visits are ignored.
     */
    #[Renderless]
    public function trackView(int $photoId): void
    {
        $photo = $this->accessiblePhotos()->findOrFail($photoId);

        if (Auth::user()?->is_admin) {
            return;
        }

        if (in_array($photo->getKey(), session()->get('viewed_photos', []), true)) {
            return;
        }

        session()->push('viewed_photos', $photo->getKey());

        Photo::query()->whereKey($photo->getKey())->increment('views_count');
    }

    /**
     * Who the ratings belong to: the signed-in user, or the visitor's browser.
     *
     * @return array{user_id: int|string}|array{visitor_token: string}|null
     */
    private function ratingOwner(): ?array
    {
        $user = Auth::user();

        if ($user !== null) {
            return ['user_id' => $user->getKey()];
        }

        $token = app(Visitor::class)->existingToken();

        return $token === null ? null : ['visitor_token' => $token];
    }

    private function visitorKey(): string
    {
        return 'visitor:'.(request()->ip() ?? 'unknown');
    }

    /**
     * Photos in the galleries this visitor is allowed to open.
     *
     * @return Builder<Photo>
     */
    private function accessiblePhotos(): Builder
    {
        $user = Auth::user();
        $access = app(GalleryAccess::class);

        if ($this->favoritesOnly) {
            return Photo::query()->whereIn('gallery_id', $access->accessibleGalleryIds($user));
        }

        abort_unless($this->gallery !== null && $access->canView($this->gallery, $user), 403);

        return Photo::query()->whereBelongsTo($this->gallery);
    }

    /**
     * The photos shown in the grid: the whole gallery, or only the favourites.
     *
     * @return Builder<Photo>
     */
    private function listedPhotos(): Builder
    {
        $query = $this->accessiblePhotos();

        if (! $this->favoritesOnly) {
            return $query;
        }

        if (Auth::check()) {
            return $query->whereHas('favoritedBy', fn (Builder $users) => $users->whereKey(Auth::id()));
        }

        return $query->whereHas(
            'visitorFavorites',
            fn (Builder $favorites) => $favorites->where('visitor_token', app(Visitor::class)->existingToken() ?? ''),
        );
    }

    private function withinRateLimit(int|string $userId): bool
    {
        $key = "photo-actions:{$userId}";

        if (RateLimiter::tooManyAttempts($key, 90)) {
            Flux::toast(variant: 'warning', text: __('You are going too fast. Please wait a moment.'));

            return false;
        }

        RateLimiter::hit($key, 60);

        return true;
    }

    /**
     * @return array{rating: int, favorite: bool, average: float|null, count: int}
     */
    private function stateFor(Photo $photo): array
    {
        $user = Auth::user();
        $owner = $this->ratingOwner();
        $token = app(Visitor::class)->existingToken();

        $summary = Rating::query()
            ->where('photo_id', $photo->getKey())
            ->selectRaw('avg(stars) as average_stars, count(*) as total')
            ->first();

        return [
            'rating' => $owner === null
                ? 0
                : (int) Rating::query()->whereBelongsTo($photo)->where($owner)->value('stars'),
            'favorite' => $user !== null
                ? $user->favoritePhotos()->whereKey($photo->getKey())->exists()
                : $token !== null && VisitorFavorite::query()->where(['visitor_token' => $token, 'photo_id' => $photo->getKey()])->exists(),
            'average' => $summary?->average_stars !== null ? round((float) $summary->average_stars, 1) : null,
            'count' => (int) ($summary?->total ?? 0),
        ];
    }
}; ?>

<div
    x-data="photoGallery({
        labels: @js([
            'rate' => __('Rate this image'),
            'rateStars' => __('Rate :stars out of 5 stars'),
            'favorite' => __('Save to favourites'),
            'noRatings' => __('No ratings yet'),
            'oneRating' => __('1 rating'),
            'manyRatings' => __(':count ratings'),
            'download' => __('Download image'),
        ]),
    })"
>
    <template x-ref="icons">
        <flux:icon.star variant="solid" data-icon="star" />
        <flux:icon.heart variant="solid" data-icon="heart" />
    </template>

    @if ($this->photos->isEmpty())
        <div class="flex flex-col items-center gap-3 rounded-xl border border-dashed border-zinc-300 px-6 py-16 text-center dark:border-zinc-700">
            <flux:icon.photo class="size-10 text-zinc-400" />

            <flux:heading size="lg">
                {{ $favoritesOnly ? __('No favourites yet') : __('No images here yet') }}
            </flux:heading>

            <flux:text>
                {{ $favoritesOnly ? __('Tap the heart on any image to save it here.') : __('New images are added regularly. Please check back soon.') }}
            </flux:text>
        </div>
    @else
        <div class="columns-1 gap-5 sm:columns-2 lg:columns-3">
            @foreach ($this->photos as $photo)
                @php
                    $userRating = $this->ratings[$photo->id] ?? 0;
                    $isFavorite = in_array($photo->id, $this->favoriteIds, true);
                    [$largeWidth, $largeHeight] = $photo->largeDimensions();
                    $exif = $photo->exifSummary();
                    $downloadable = (bool) $photo->gallery?->allow_downloads;
                @endphp

                <figure wire:key="photo-{{ $photo->id }}" class="mb-6 break-inside-avoid">
                    <a
                        href="{{ $downloadable ? $photo->largeUrl() : '#' }}"
                        data-pswp-src="{{ $photo->largeUrl() }}"
                        @if ($downloadable) data-allow-download @endif
                        data-photo-id="{{ $photo->id }}"
                        data-pswp-width="{{ $largeWidth }}"
                        data-pswp-height="{{ $largeHeight }}"
                        data-rating="{{ $userRating }}"
                        data-favorite="{{ $isFavorite ? 1 : 0 }}"
                        data-average="{{ $photo->ratings_avg_stars !== null ? round((float) $photo->ratings_avg_stars, 1) : '' }}"
                        data-count="{{ $photo->ratings_count }}"
                        aria-label="{{ __('View :title full size', ['title' => $photo->title]) }}"
                        class="group relative isolate block transform-gpu overflow-hidden rounded-xl bg-zinc-200 dark:bg-zinc-800"
                        style="aspect-ratio: {{ $photo->aspectRatio() }}"
                    >
                        <img
                            src="{{ $photo->thumbUrl() }}"
                            alt="{{ $photo->title }}"
                            width="{{ $largeWidth }}"
                            height="{{ $largeHeight }}"
                            loading="lazy"
                            decoding="async"
                            @unless ($downloadable) draggable="false" @endunless
                            class="size-full rounded-[inherit] object-cover transition duration-500 group-hover:scale-[1.02]"
                        />

                        <span class="absolute inset-x-0 bottom-0 block bg-linear-to-t from-black/85 via-black/55 to-transparent px-4 pt-12 pb-3 text-white">
                            <span class="block text-sm leading-snug font-semibold">{{ $photo->title }}</span>

                            @if (filled($photo->description))
                                <span class="mt-0.5 line-clamp-2 block text-xs text-white/85">{{ $photo->description }}</span>
                            @endif

                            @if ($exif !== '')
                                <span class="mt-1 line-clamp-2 block text-[11px] text-white/65">{{ $exif }}</span>
                            @endif
                        </span>

                        <span class="hidden" data-pswp-caption>
                            <span class="pswp-caption-title">{{ $photo->title }}</span>

                            @if (filled($photo->description))
                                <span class="pswp-caption-description">{{ $photo->description }}</span>
                            @endif

                            @if ($exif !== '')
                                <span class="pswp-caption-exif">{{ $exif }}</span>
                            @endif

                            <span class="pswp-caption-sku">{{ $photo->sku }}</span>
                        </span>
                    </a>

                    <div class="mt-2 flex items-center justify-between gap-3">
                        <x-star-rating
                            :photo="$photo"
                            :rating="$userRating"
                            :average="$photo->ratings_avg_stars"
                            :count="$photo->ratings_count"
                        />

                        <div class="flex shrink-0 items-center gap-2">
                            <span class="font-mono text-[11px] tracking-wide text-zinc-400 dark:text-zinc-500">{{ $photo->sku }}</span>

                            <button
                                type="button"
                                wire:click="toggleFavorite({{ $photo->id }})"
                                aria-label="{{ __('Save to favourites') }}"
                                aria-pressed="{{ $isFavorite ? 'true' : 'false' }}"
                                class="cursor-pointer rounded p-1 transition hover:scale-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-rose-400"
                            >
                                <flux:icon.heart
                                    :variant="$isFavorite ? 'solid' : 'outline'"
                                    :class="'size-5 '.($isFavorite ? 'text-rose-500' : 'text-zinc-400 dark:text-zinc-500')"
                                />
                            </button>
                        </div>
                    </div>
                </figure>
            @endforeach
        </div>

        @if ($this->total > $this->photos->count())
            <div class="mt-4 flex justify-center" wire:intersect="loadMore">
                <flux:button wire:click="loadMore" variant="subtle" icon="arrow-down">
                    {{ __('Load more') }}
                </flux:button>
            </div>
        @endif
    @endif
</div>
