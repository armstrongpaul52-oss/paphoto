@php
    $navGalleries = $navGalleries ?? collect();
@endphp

<div {{ $attributes->class('flex flex-col items-center gap-3 px-2 py-2 text-xs text-zinc-500 dark:text-zinc-400') }}>
    <nav aria-label="{{ __('Site') }}" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
        @foreach ($navGalleries as $navGallery)
            <a href="{{ route('galleries.show', $navGallery) }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ $navGallery->name }}</a>
        @endforeach

        <a href="{{ route('about') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('About') }}</a>
        <a href="{{ route('contact') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('Contact') }}</a>
    </nav>

    <nav aria-label="{{ __('Legal') }}" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1">
        <a href="{{ route('privacy') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('Privacy') }}</a>
        <a href="{{ route('cookies') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('Cookies') }}</a>
    </nav>

    <nav aria-label="{{ __('Social media') }}" class="flex flex-wrap items-center justify-center gap-x-4 gap-y-2">
        @foreach (array_filter(config('portfolio.social')) as $network => $url)
            <a
                href="{{ $url }}"
                target="_blank"
                rel="noopener noreferrer me"
                title="{{ $network }}"
                aria-label="{{ $network }}"
                class="transition hover:text-zinc-900 dark:hover:text-white"
            ><x-social-icon :network="$network" class="size-5" /></a>
        @endforeach
    </nav>

    <p>&copy; {{ now()->year }} {{ config('portfolio.name') }}</p>
</div>
