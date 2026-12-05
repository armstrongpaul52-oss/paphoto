@props([
    'title' => null,
    'description' => null,
])

@php
    $navGalleries = $navGalleries ?? collect();
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="dark">
    <head>
        @include('partials.head')

        <meta name="description" content="{{ $description ?? config('portfolio.description') }}">
    </head>
    <body
        class="flex min-h-screen flex-col bg-white text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100"
        @unless (config('portfolio.downloads.enabled'))
            data-protect-images
            data-copyright-message="{{ __('© :year :name. All rights reserved. Images may not be downloaded or copied without permission.', ['year' => now()->year, 'name' => config('portfolio.name')]) }}"
        @endunless
    >
        <flux:header container class="border-b border-zinc-200 bg-white/90 backdrop-blur dark:border-zinc-800 dark:bg-zinc-950/90">
            <flux:sidebar.toggle class="mr-2 lg:hidden" icon="bars-2" inset="left" />

            <x-app-logo href="{{ route('home') }}" wire:navigate />

            <flux:navbar class="-mb-px max-lg:hidden">
                @foreach ($navGalleries as $navGallery)
                    <flux:navbar.item
                        :href="route('galleries.show', $navGallery)"
                        :current="url()->current() === route('galleries.show', $navGallery)"
                        wire:navigate
                    >
                        {{ $navGallery->name }}
                    </flux:navbar.item>
                @endforeach

                <flux:navbar.item :href="route('about')" :current="request()->routeIs('about')" wire:navigate>
                    {{ __('About') }}
                </flux:navbar.item>

                <flux:navbar.item :href="route('contact')" :current="request()->routeIs('contact')" wire:navigate>
                    {{ __('Contact') }}
                </flux:navbar.item>
            </flux:navbar>

            <flux:spacer />

            <flux:radio.group
                x-data
                variant="segmented"
                size="sm"
                x-model="$flux.appearance"
                :aria-label="__('Appearance')"
                class="me-2 w-auto max-sm:hidden"
                data-test="appearance-switch"
            >
                <flux:radio value="light" icon="sun" :aria-label="__('Light')" :title="__('Light')" />
                <flux:radio value="dark" icon="moon" :aria-label="__('Dark')" :title="__('Dark')" />
                <flux:radio value="system" icon="computer-desktop" :aria-label="__('System')" :title="__('System')" />
            </flux:radio.group>

            <flux:navbar class="me-1.5 py-0!">
                <flux:tooltip :content="__('Favourites')" position="bottom">
                    <flux:navbar.item
                        class="h-10 [&>div>svg]:size-5"
                        icon="heart"
                        :href="route('favorites')"
                        :current="request()->routeIs('favorites')"
                        :label="__('Favourites')"
                        wire:navigate
                    />
                </flux:tooltip>
            </flux:navbar>

            @auth
                <x-desktop-user-menu />
            @else
                <div class="flex items-center gap-2">
                    <div class="max-lg:hidden">
                        <x-guest-menu />
                    </div>

                    <flux:button :href="route('login')" variant="ghost" size="sm" wire:navigate>
                        {{ __('Log in') }}
                    </flux:button>

                    @if (Route::has('register'))
                        <flux:button :href="route('register')" variant="primary" size="sm" wire:navigate>
                            {{ __('Sign up') }}
                        </flux:button>
                    @endif
                </div>
            @endauth
        </flux:header>

        <flux:sidebar collapsible="mobile" sticky class="border-e border-zinc-200 bg-zinc-50 lg:hidden dark:border-zinc-700 dark:bg-zinc-900">
            <flux:sidebar.header>
                <x-app-logo :sidebar="true" href="{{ route('home') }}" wire:navigate />
                <flux:sidebar.collapse class="in-data-flux-sidebar-on-desktop:not-in-data-flux-sidebar-collapsed-desktop:-mr-2" />
            </flux:sidebar.header>

            <flux:sidebar.nav>
                @if ($navGalleries->isNotEmpty())
                    <flux:sidebar.group :heading="__('Galleries')" class="grid">
                        @foreach ($navGalleries as $navGallery)
                            <flux:sidebar.item
                                icon="photo"
                                :href="route('galleries.show', $navGallery)"
                                :current="url()->current() === route('galleries.show', $navGallery)"
                                wire:navigate
                            >
                                {{ $navGallery->name }}
                            </flux:sidebar.item>
                        @endforeach
                    </flux:sidebar.group>
                @endif

                <flux:sidebar.group :heading="__('Pages')" class="grid">
                    <flux:sidebar.item icon="user" :href="route('about')" :current="request()->routeIs('about')" wire:navigate>
                        {{ __('About') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="envelope" :href="route('contact')" :current="request()->routeIs('contact')" wire:navigate>
                        {{ __('Contact') }}
                    </flux:sidebar.item>

                    <flux:sidebar.item icon="heart" :href="route('favorites')" :current="request()->routeIs('favorites')" wire:navigate>
                        {{ __('Favourites') }}
                    </flux:sidebar.item>
                </flux:sidebar.group>

                @auth
                    <flux:sidebar.group :heading="__('Account')" class="grid">
                        @can('access-admin')
                            <flux:sidebar.item icon="squares-2x2" :href="route('admin.dashboard')" wire:navigate>
                                {{ __('Admin') }}
                            </flux:sidebar.item>
                        @endcan

                        <flux:sidebar.item icon="cog" :href="route('profile.edit')" wire:navigate>
                            {{ __('Settings') }}
                        </flux:sidebar.item>
                    </flux:sidebar.group>
                @endauth
            </flux:sidebar.nav>

            <flux:sidebar.spacer />

            <div class="flex flex-col gap-3 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                <flux:radio.group x-data variant="segmented" size="sm" x-model="$flux.appearance" :aria-label="__('Appearance')">
                    <flux:radio value="light" icon="sun" :aria-label="__('Light')" />
                    <flux:radio value="dark" icon="moon" :aria-label="__('Dark')" />
                    <flux:radio value="system" icon="computer-desktop" :aria-label="__('System')" />
                </flux:radio.group>

                <x-menu-footer />
            </div>
        </flux:sidebar>

        <main class="flex-1">
            {{ $slot }}
        </main>

        <footer class="border-t border-zinc-200 dark:border-zinc-800">
            <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-6 py-8 text-sm text-zinc-500 sm:flex-row lg:px-8 dark:text-zinc-400">
                <p>&copy; {{ now()->year }} {{ config('portfolio.name') }}</p>

                <nav aria-label="{{ __('Site') }}" class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
                    @foreach ($navGalleries as $navGallery)
                        <a href="{{ route('galleries.show', $navGallery) }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ $navGallery->name }}</a>
                    @endforeach

                    <a href="{{ route('about') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('About') }}</a>
                    <a href="{{ route('contact') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('Contact') }}</a>
                    <a href="{{ route('privacy') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('Privacy') }}</a>
                    <a href="{{ route('cookies') }}" wire:navigate class="transition hover:text-zinc-900 dark:hover:text-white">{{ __('Cookies') }}</a>
                    <button type="button" x-data x-on:click="$dispatch('open-cookie-consent')" class="cursor-pointer transition hover:text-zinc-900 dark:hover:text-white" data-test="cookie-settings-link">{{ __('Cookie settings') }}</button>
                </nav>

                <nav aria-label="{{ __('Social media') }}" class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
                    @foreach (array_filter(config('portfolio.social')) as $network => $url)
                        <a
                            href="{{ $url }}"
                            target="_blank"
                            rel="noopener noreferrer me"
                            title="{{ $network }}"
                            aria-label="{{ $network }}"
                            class="transition hover:text-zinc-900 dark:hover:text-white"
                        ><x-social-icon :network="$network" class="size-6" /></a>
                    @endforeach
                </nav>
            </div>
        </footer>

        @persist('toast')
            <flux:toast.group>
                <flux:toast />
            </flux:toast.group>
        @endpersist

        <x-cookie-consent />

        @fluxScripts
    </body>
</html>
