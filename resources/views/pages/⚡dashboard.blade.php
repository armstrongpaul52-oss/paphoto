<?php

use App\Models\Rating;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public'), Title('Your account')] class extends Component {
    /**
     * Administrators manage the site from the admin area instead.
     */
    public function mount(): void
    {
        if (Auth::user()->is_admin) {
            $this->redirectRoute('admin.dashboard', navigate: true);
        }
    }

    #[Computed]
    public function favoritesCount(): int
    {
        return Auth::user()->favoritePhotos()->count();
    }

    #[Computed]
    public function ratingsCount(): int
    {
        return Auth::user()->ratings()->count();
    }

    /**
     * @return Collection<int, Rating>
     */
    #[Computed]
    public function recentRatings(): Collection
    {
        return Auth::user()
            ->ratings()
            ->with(['photo.gallery', 'photo.media'])
            ->latest('updated_at')
            ->limit(6)
            ->get();
    }
}; ?>

<div class="mx-auto max-w-5xl px-6 py-12 lg:px-8">
    <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">
        {{ __('Welcome, :name', ['name' => auth()->user()->name]) }}
    </h1>

    <flux:text class="mt-3 text-base">
        {{ __('Rate images and save your favourites while you browse the galleries.') }}
    </flux:text>

    <div class="mt-8 grid gap-4 sm:grid-cols-2">
        <a href="{{ route('favorites') }}" wire:navigate class="flex items-center gap-4 rounded-xl border border-zinc-200 p-5 transition hover:bg-zinc-50 dark:border-zinc-800 dark:hover:bg-zinc-900">
            <flux:icon.heart variant="solid" class="size-8 text-rose-500" />

            <span>
                <span class="block text-2xl font-semibold">{{ $this->favoritesCount }}</span>
                <span class="block text-sm text-zinc-500 dark:text-zinc-400">{{ __('Favourites') }}</span>
            </span>
        </a>

        <div class="flex items-center gap-4 rounded-xl border border-zinc-200 p-5 dark:border-zinc-800">
            <flux:icon.star variant="solid" class="size-8 text-amber-400" />

            <span>
                <span class="block text-2xl font-semibold">{{ $this->ratingsCount }}</span>
                <span class="block text-sm text-zinc-500 dark:text-zinc-400">{{ __('Images rated') }}</span>
            </span>
        </div>
    </div>

    @if ($this->recentRatings->isNotEmpty())
        <section class="mt-12">
            <flux:heading size="lg" level="2">{{ __('Your recent ratings') }}</flux:heading>

            <div class="mt-4 grid grid-cols-2 gap-4 sm:grid-cols-3 lg:grid-cols-6">
                @foreach ($this->recentRatings as $rating)
                    <a
                        wire:key="rating-{{ $rating->id }}"
                        href="{{ route('galleries.show', $rating->photo->gallery) }}"
                        wire:navigate
                        class="group block"
                    >
                        <span class="block aspect-square overflow-hidden rounded-lg bg-zinc-200 dark:bg-zinc-800">
                            <img
                                src="{{ $rating->photo->thumbUrl() }}"
                                alt="{{ $rating->photo->title }}"
                                loading="lazy"
                                class="size-full object-cover transition duration-500 group-hover:scale-105"
                            />
                        </span>

                        <span class="mt-2 block truncate text-sm font-medium">{{ $rating->photo->title }}</span>
                        <span class="block text-xs text-amber-500">{{ str_repeat('★', $rating->stars) }}<span class="text-zinc-300 dark:text-zinc-600">{{ str_repeat('★', 5 - $rating->stars) }}</span></span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
</div>
