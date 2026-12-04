<x-layouts::public :title="__('Unsubscribed')">
    <div class="mx-auto max-w-2xl px-6 py-14 lg:px-8">
        <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('You are unsubscribed') }}</h1>

        <p class="mt-6 text-lg leading-relaxed text-zinc-700 dark:text-zinc-300">
            {{ __('You will no longer get emails about new images. You can turn them back on at any time in your profile settings.') }}
        </p>

        <div class="mt-8 flex flex-wrap gap-3">
            <flux:button variant="primary" :href="route('home')" wire:navigate>{{ __('Back to the portfolio') }}</flux:button>

            @auth
                <flux:button :href="route('profile.edit')" wire:navigate>{{ __('Profile settings') }}</flux:button>
            @endauth
        </div>
    </div>
</x-layouts::public>
