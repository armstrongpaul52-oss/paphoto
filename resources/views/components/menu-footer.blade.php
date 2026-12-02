<div {{ $attributes->class('flex flex-col items-center gap-3 px-2 py-2 text-xs text-zinc-500 dark:text-zinc-400') }}>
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
