<?php

use App\Support\Visitor;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public'), Title('Cookie policy')] class extends Component {
    /**
     * @return list<array{name: string, purpose: string, lifetime: string}>
     */
    #[Computed]
    public function essential(): array
    {
        return [
            [
                'name' => (string) config('session.cookie'),
                'purpose' => __('Keeps you signed in and remembers things such as an unlocked private gallery while you browse.'),
                'lifetime' => __('Until you close the browser, or :minutes minutes after your last visit', ['minutes' => (int) config('session.lifetime')]),
            ],
            [
                'name' => 'XSRF-TOKEN',
                'purpose' => __('Protects forms and actions from being sent by other websites.'),
                'lifetime' => __('Same as the session cookie'),
            ],
            [
                'name' => 'remember_web_…',
                'purpose' => __('Keeps you signed in on this device if you tick "Remember me" when you log in.'),
                'lifetime' => __('Up to 5 years'),
            ],
            [
                'name' => Visitor::CONSENT_COOKIE,
                'purpose' => __('Remembers your choice in the cookie dialog so we do not ask you again.'),
                'lifetime' => __('180 days'),
            ],
        ];
    }

    /**
     * @return list<array{name: string, purpose: string, lifetime: string}>
     */
    #[Computed]
    public function optional(): array
    {
        return [
            [
                'name' => Visitor::COOKIE,
                'purpose' => __('A random identifier for your browser, so the images you rate and save as favourites are still there when you come back without signing in. Only set if you accept all cookies.'),
                'lifetime' => __('2 years'),
            ],
        ];
    }
}; ?>

<div class="mx-auto max-w-3xl px-6 py-14 lg:px-8">
    <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Cookie policy') }}</h1>
    <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Last updated: :date', ['date' => '4 December 2026']) }}</p>

    <div class="mt-8 space-y-10 leading-relaxed text-zinc-700 dark:text-zinc-300">
        <section aria-labelledby="what">
            <flux:heading id="what" size="lg">{{ __('What cookies are') }}</flux:heading>
            <p class="mt-3">
                {{ __('Cookies are small text files that a website stores in your browser. They make a site work, and let it remember you between visits.') }}
            </p>
            <p class="mt-3">
                {{ __('This website does not use advertising, analytics or tracking cookies, and no third parties set cookies here.') }}
            </p>
        </section>

        <section aria-labelledby="essential">
            <flux:heading id="essential" size="lg">{{ __('Essential cookies') }}</flux:heading>
            <p class="mt-3">{{ __('The site cannot work without these, so they are always on.') }}</p>

            @include('partials.cookie-table', ['cookies' => $this->essential])
        </section>

        <section aria-labelledby="optional">
            <flux:heading id="optional" size="lg">{{ __('Optional cookies') }}</flux:heading>
            <p class="mt-3">{{ __('These are only set if you choose "Accept all" in the cookie dialog.') }}</p>

            @include('partials.cookie-table', ['cookies' => $this->optional])
        </section>

        <section aria-labelledby="storage">
            <flux:heading id="storage" size="lg">{{ __('Other browser storage') }}</flux:heading>
            <p class="mt-3">
                {{ __('Your choice of light, dark or system appearance is kept in your browser\'s local storage (flux.appearance) so the site looks the way you left it. It never leaves your device.') }}
            </p>
        </section>

        <section aria-labelledby="choices">
            <flux:heading id="choices" size="lg">{{ __('Your choices') }}</flux:heading>
            <p class="mt-3">
                {{ __('You can change your mind at any time:') }}
            </p>

            <div class="mt-4">
                <flux:button x-data x-on:click="$dispatch('open-cookie-consent')" data-test="cookie-settings-button">
                    {{ __('Change cookie settings') }}
                </flux:button>
            </div>

            <p class="mt-4">
                {{ __('You can also delete or block cookies in your browser settings, but then signing in may stop working. For how we use personal data, see the') }}
                <a href="{{ route('privacy') }}" wire:navigate class="underline hover:text-zinc-900 dark:hover:text-white">{{ __('privacy policy') }}</a>.
            </p>
        </section>
    </div>
</div>
