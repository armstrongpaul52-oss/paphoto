@props([
    'photo',
    'rating' => 0,
    'average' => null,
    'count' => 0,
])

<div {{ $attributes->class('flex flex-wrap items-center gap-x-2 gap-y-1') }}>
    <div class="flex items-center" role="group" aria-label="{{ __('Rate this image') }}">
        @foreach (range(1, 5) as $star)
            <button
                type="button"
                wire:click="rate({{ $photo->id }}, {{ $star }})"
                aria-label="{{ __('Rate :stars out of 5 stars', ['stars' => $star]) }}"
                aria-pressed="{{ $star === $rating ? 'true' : 'false' }}"
                class="cursor-pointer rounded p-0.5 transition hover:scale-110 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-amber-400"
            >
                <flux:icon.star
                    variant="solid"
                    :class="'size-5 '.($star <= $rating ? 'text-amber-400' : 'text-zinc-300 dark:text-zinc-600')"
                />
            </button>
        @endforeach
    </div>

    <span class="text-xs text-zinc-500 dark:text-zinc-400">
        @if ($count > 0 && $average !== null)
            {{ number_format((float) $average, 1) }} · {{ trans_choice(':count rating|:count ratings', $count) }}
        @else
            {{ __('No ratings yet') }}
        @endif
    </span>
</div>
