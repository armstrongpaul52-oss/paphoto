<?php

use App\Models\Gallery;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public'), Title('About')] class extends Component {
    /**
     * @return Collection<int, Gallery>
     */
    #[Computed]
    public function galleries(): Collection
    {
        return Gallery::query()->listed()->ordered()->get(['id', 'name', 'slug']);
    }

    /**
     * @return array<string, list<string>>
     */
    #[Computed]
    public function equipment(): array
    {
        return [
            'Wildlife' => [
                'Canon R3 mirrorless body',
                'Canon EF 500mm f/4 L II lens',
                'Canon EF 2x Tele Extender',
                'Canon EF 100mm f/2.8 L macro lens',
            ],
            'People & portraits' => [
                'Canon 5D Mk IV body',
                'Canon EF 85mm f/1.4 L lens',
                'Canon EF 70-200mm f/2.8 L II lens',
                'Strobe lights and backdrops',
            ],
            'Travel' => [
                'Canon R3 mirrorless body',
                'Canon EF 24-70mm f/2.8 L II lens',
                'Canon RF 100-500mm f/4.5-7.1 L lens',
            ],
        ];
    }
}; ?>

<div class="mx-auto max-w-5xl px-6 py-14 lg:px-8">
    <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('About Paul') }}</h1>

    <div class="mt-8 grid items-start gap-10 md:grid-cols-5">
        <img
            src="{{ asset('images/me.jpg') }}"
            alt="{{ __('Portrait of Paul Armstrong') }}"
            width="1200"
            height="1500"
            class="w-full rounded-xl object-cover md:col-span-2"
        />

        <div class="space-y-6 text-lg leading-relaxed text-zinc-700 md:col-span-3 dark:text-zinc-300">
            <p>
                {{ __("I'm Paul Armstrong, a photographer drawn to people, wildlife and travel. I'm happiest out with a camera, watching for the moment when a scene comes together.") }}
            </p>

            <p>
                {{ __('This site brings my favourite images together in galleries. Every photograph shows its title, a short description and the camera settings it was taken with, so you can see how it was made.') }}
            </p>

            <p>
                {{ __('If you have been given a password for a private gallery, use the link that was sent to you and enter the password when asked.') }}
            </p>
        </div>
    </div>

    <nav aria-label="{{ __('Social media') }}" class="mt-8 flex flex-wrap items-center gap-5 text-zinc-500 dark:text-zinc-400">
        @foreach (array_filter(config('portfolio.social')) as $network => $url)
            <a
                href="{{ $url }}"
                target="_blank"
                rel="noopener noreferrer me"
                title="{{ $network }}"
                aria-label="{{ $network }}"
                class="transition hover:text-zinc-900 dark:hover:text-white"
            ><x-social-icon :network="$network" class="size-7" /></a>
        @endforeach
    </nav>

    @if ($this->galleries->isNotEmpty())
        <div class="mt-10 flex flex-wrap gap-3">
            @foreach ($this->galleries as $gallery)
                <flux:button wire:key="about-gallery-{{ $gallery->id }}" :href="route('galleries.show', $gallery)" wire:navigate icon="photo">
                    {{ $gallery->name }}
                </flux:button>
            @endforeach
        </div>
    @endif

    <flux:separator class="my-12" />

    <section aria-labelledby="equipment-heading">
        <flux:heading id="equipment-heading" size="lg">{{ __('Equipment') }}</flux:heading>

        <div class="mt-6 grid gap-8 sm:grid-cols-3">
            @foreach ($this->equipment as $category => $items)
                <flux:card class="bg-slate 200 dark:bg-slate-850">
                    <div wire:key="equipment-{{ str($category)->slug() }}">
                        <flux:heading>{{ __($category) }}</flux:heading>

                        <ul class="mt-3 space-y-2 text-zinc-700 dark:text-zinc-300">
                            @foreach ($items as $item)
                                <li>{{ $item }}</li>
                            @endforeach
                        </ul>
                    </div>
                </flux:card>

            @endforeach
        </div>
    </section>

    <flux:separator class="my-12" />

    <div class="flex flex-col items-start gap-4">
        <flux:heading size="lg">{{ __('Say hello') }}</flux:heading>

        <flux:text>{{ __('Questions about an image, or want to talk about a shoot? Send me a message.') }}</flux:text>

        <flux:button variant="primary" :href="route('contact')" wire:navigate icon="envelope">
            {{ __('Contact') }}
        </flux:button>
    </div>
</div>
