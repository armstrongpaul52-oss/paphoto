<?php

use App\Models\Gallery;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Component;

new #[Layout('layouts::public')] class extends Component {
    /**
     * The galleries everyone can browse, each with its most recent image as the cover.
     *
     * @return Collection<int, Gallery>
     */
    #[Computed]
    public function galleries(): Collection
    {
        return Gallery::query()
            ->listed()
            ->ordered()
            ->with('coverPhoto.media')
            ->withCount('photos')
            ->get();
    }
}; ?>

<div>
    <section class="relative isolate flex min-h-[70vh] items-center overflow-hidden bg-zinc-900 text-white">
        <img
            src="{{ asset('images/hero.jpg') }}"
            alt="{{ __('Hikers crossing a ridge of a vast red sand dune') }}"
            width="2400"
            height="1600"
            fetchpriority="high"
            class="absolute inset-0 -z-20 size-full object-cover"
        />

        <div class="absolute inset-0 -z-10 bg-linear-to-b from-black/60 via-black/45 to-black/75"></div>

        <div class="mx-auto flex w-full max-w-7xl flex-col items-center gap-6 px-6 py-24 text-center sm:py-32 lg:px-8">
            <h1 class="text-4xl font-semibold tracking-tight text-balance drop-shadow-lg sm:text-6xl">
                {{ config('portfolio.name') }}
            </h1>

            <p class="max-w-2xl text-lg text-pretty text-white/90 drop-shadow">
                {{ __('Photographs of people, wildlife and the places I travel to.') }}
            </p>

            <div class="flex flex-wrap items-center justify-center gap-3">
                <flux:button variant="primary" href="#galleries" icon="photo">
                    {{ __('Browse the galleries') }}
                </flux:button>

                <flux:button :href="route('contact')" wire:navigate>
                    {{ __('Get in touch') }}
                </flux:button>
            </div>
        </div>
    </section>

    <section id="galleries" class="mx-auto max-w-7xl scroll-mt-20 px-6 py-16 lg:px-8">
        <flux:heading size="xl" level="2">{{ __('Galleries') }}</flux:heading>

        @if ($this->galleries->isEmpty())
            <flux:text class="mt-4">{{ __('The galleries are being prepared. Please check back soon.') }}</flux:text>
        @else
            <div class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($this->galleries as $gallery)
                    <a
                        wire:key="gallery-{{ $gallery->id }}"
                        href="{{ route('galleries.show', $gallery) }}"
                        wire:navigate
                        class="group relative flex aspect-4/5 flex-col justify-end overflow-hidden rounded-xl bg-zinc-200 dark:bg-zinc-800"
                    >
                        @if ($gallery->coverPhoto !== null)
                            <img
                                src="{{ $gallery->coverPhoto->thumbUrl() }}"
                                alt="{{ $gallery->name }}"
                                loading="lazy"
                                decoding="async"
                                class="absolute inset-0 size-full object-cover transition duration-700 group-hover:scale-105"
                            />
                        @else
                            <flux:icon.photo class="absolute inset-0 m-auto size-12 text-zinc-400 dark:text-zinc-600" />
                        @endif

                        <span class="relative block bg-linear-to-t from-black/85 via-black/50 to-transparent px-6 pt-16 pb-6 text-white">
                            <span class="block text-2xl font-semibold">{{ $gallery->name }}</span>

                            @if (filled($gallery->description))
                                <span class="mt-1 line-clamp-2 block text-sm text-white/80">{{ $gallery->description }}</span>
                            @endif

                            <span class="mt-3 block text-xs tracking-wide text-white/60 uppercase">
                                {{ trans_choice(':count image|:count images', $gallery->photos_count) }}
                            </span>
                        </span>
                    </a>
                @endforeach
            </div>
        @endif
    </section>
</div>
