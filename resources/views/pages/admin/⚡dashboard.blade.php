<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\Rating;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Overview')] class extends Component {
    /**
     * @return array{photos: int, views: int, viewedPhotos: int, ratings: int, ratedPhotos: int, averageRating: float|null, favorites: int}
     */
    #[Computed]
    public function totals(): array
    {
        $average = Rating::query()->avg('stars');

        return [
            'photos' => Photo::query()->count(),
            'views' => (int) Photo::query()->sum('views_count'),
            'viewedPhotos' => Photo::query()->where('views_count', '>', 0)->count(),
            'ratings' => Rating::query()->count(),
            'ratedPhotos' => Rating::query()->distinct()->count('photo_id'),
            'averageRating' => $average === null ? null : round((float) $average, 1),
            'favorites' => DB::table('favorites')->count() + DB::table('visitor_favorites')->count(),
        ];
    }

    /**
     * @return Collection<int, Photo>
     */
    #[Computed]
    public function mostViewed(): Collection
    {
        return Photo::query()
            ->with(['gallery', 'media'])
            ->where('views_count', '>', 0)
            ->orderByDesc('views_count')
            ->orderBy('id')
            ->limit(10)
            ->get();
    }

    /**
     * @return Collection<int, Photo>
     */
    #[Computed]
    public function topRated(): Collection
    {
        return Photo::query()
            ->with(['gallery', 'media'])
            ->withAvg('ratings', 'stars')
            ->withCount('ratings')
            ->whereHas('ratings')
            ->orderByDesc('ratings_avg_stars')
            ->orderByDesc('ratings_count')
            ->orderBy('id')
            ->limit(10)
            ->get();
    }

    /**
     * @return Collection<int, Gallery>
     */
    #[Computed]
    public function galleries(): Collection
    {
        return Gallery::query()
            ->ordered()
            ->withCount('photos')
            ->withSum('photos', 'views_count')
            ->get();
    }
}; ?>

<section class="flex w-full flex-col gap-8">
    <div>
        <flux:heading size="xl" level="1">{{ __('Overview') }}</flux:heading>

        <flux:text class="mt-1">
            {{ __('How visitors use the site. A view is counted when someone opens an image; your own visits are not counted.') }}
        </flux:text>
    </div>

    @php
        $totals = $this->totals;

        $stats = [
            ['label' => __('Images'), 'value' => number_format($totals['photos']), 'icon' => 'photo', 'color' => 'text-zinc-500'],
            ['label' => __('Images viewed'), 'value' => number_format($totals['viewedPhotos']), 'hint' => __('of :total images', ['total' => number_format($totals['photos'])]), 'icon' => 'eye', 'color' => 'text-sky-500'],
            ['label' => __('Total views'), 'value' => number_format($totals['views']), 'icon' => 'chart-bar', 'color' => 'text-sky-500'],
            ['label' => __('Images rated'), 'value' => number_format($totals['ratedPhotos']), 'hint' => __('of :total images', ['total' => number_format($totals['photos'])]), 'icon' => 'star', 'color' => 'text-amber-400'],
            ['label' => __('Ratings given'), 'value' => number_format($totals['ratings']), 'icon' => 'star', 'color' => 'text-amber-400'],
            ['label' => __('Average rating'), 'value' => $totals['averageRating'] === null ? '–' : number_format($totals['averageRating'], 1).' / 5', 'icon' => 'star', 'color' => 'text-amber-400'],
            ['label' => __('Favourites saved'), 'value' => number_format($totals['favorites']), 'icon' => 'heart', 'color' => 'text-rose-500'],
        ];
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" data-test="stats">
        @foreach ($stats as $stat)
            <flux:card wire:key="stat-{{ $loop->index }}" class="flex items-center gap-4">
                <flux:icon :name="$stat['icon']" variant="solid" :class="'size-8 '.$stat['color']" />

                <div>
                    <div class="text-2xl font-semibold">{{ $stat['value'] }}</div>
                    <div class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $stat['label'] }}
                        @isset($stat['hint'])
                            <span class="text-zinc-400 dark:text-zinc-500">· {{ $stat['hint'] }}</span>
                        @endisset
                    </div>
                </div>
            </flux:card>
        @endforeach
    </div>

    <div class="grid gap-6 xl:grid-cols-2">
        <flux:card data-test="most-viewed">
            <flux:heading size="lg" level="2">{{ __('Top 10 most viewed') }}</flux:heading>

            @if ($this->mostViewed->isEmpty())
                <flux:text class="mt-4">{{ __('No images have been viewed yet.') }}</flux:text>
            @else
                <flux:table class="mt-4">
                    <flux:table.columns>
                        <flux:table.column>#</flux:table.column>
                        <flux:table.column>{{ __('Image') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Views') }}</flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($this->mostViewed as $photo)
                            <flux:table.row :key="'viewed-'.$photo->id">
                                <flux:table.cell>{{ $loop->iteration }}</flux:table.cell>

                                <flux:table.cell>
                                    <a href="{{ route('admin.photos.edit', $photo) }}" wire:navigate class="flex items-center gap-3">
                                        <img src="{{ $photo->thumbUrl() }}" alt="" class="size-10 shrink-0 rounded object-cover" loading="lazy" />

                                        <span class="min-w-0">
                                            <span class="block truncate font-medium">{{ $photo->title }}</span>
                                            <span class="block truncate font-mono text-xs text-zinc-500">{{ $photo->sku }} · {{ $photo->gallery->name }}</span>
                                        </span>
                                    </a>
                                </flux:table.cell>

                                <flux:table.cell align="end" class="font-medium">{{ number_format($photo->views_count) }}</flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>

        <flux:card data-test="top-rated">
            <flux:heading size="lg" level="2">{{ __('Top 10 rated') }}</flux:heading>

            @if ($this->topRated->isEmpty())
                <flux:text class="mt-4">{{ __('No images have been rated yet.') }}</flux:text>
            @else
                <flux:table class="mt-4">
                    <flux:table.columns>
                        <flux:table.column>#</flux:table.column>
                        <flux:table.column>{{ __('Image') }}</flux:table.column>
                        <flux:table.column align="end">{{ __('Rating') }}</flux:table.column>
                    </flux:table.columns>

                    <flux:table.rows>
                        @foreach ($this->topRated as $photo)
                            <flux:table.row :key="'rated-'.$photo->id">
                                <flux:table.cell>{{ $loop->iteration }}</flux:table.cell>

                                <flux:table.cell>
                                    <a href="{{ route('admin.photos.edit', $photo) }}" wire:navigate class="flex items-center gap-3">
                                        <img src="{{ $photo->thumbUrl() }}" alt="" class="size-10 shrink-0 rounded object-cover" loading="lazy" />

                                        <span class="min-w-0">
                                            <span class="block truncate font-medium">{{ $photo->title }}</span>
                                            <span class="block truncate font-mono text-xs text-zinc-500">{{ $photo->sku }} · {{ $photo->gallery->name }}</span>
                                        </span>
                                    </a>
                                </flux:table.cell>

                                <flux:table.cell align="end">
                                    <span class="font-medium text-amber-500">★ {{ number_format((float) $photo->ratings_avg_stars, 1) }}</span>
                                    <span class="block text-xs text-zinc-500">{{ trans_choice(':count rating|:count ratings', $photo->ratings_count) }}</span>
                                </flux:table.cell>
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                </flux:table>
            @endif
        </flux:card>
    </div>

    <flux:card>
        <flux:heading size="lg" level="2">{{ __('By gallery') }}</flux:heading>

        <flux:table class="mt-4">
            <flux:table.columns>
                <flux:table.column>{{ __('Gallery') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Images') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Views') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->galleries as $gallery)
                    <flux:table.row :key="'gallery-'.$gallery->id">
                        <flux:table.cell>
                            <span class="font-medium">{{ $gallery->name }}</span>
                            <span class="ms-2 font-mono text-xs text-zinc-500">{{ $gallery->code }}</span>
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ number_format($gallery->photos_count) }}</flux:table.cell>
                        <flux:table.cell align="end">{{ number_format((int) $gallery->photos_sum_views_count) }}</flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>
</section>
