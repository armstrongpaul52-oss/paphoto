@persist('cookie-consent')
    <div
        x-data="{
            open: false,
            init() {
                this.open = this.read() === null
            },
            read() {
                const match = document.cookie.match(/(?:^|; )cookie_consent=([^;]*)/)

                return match ? decodeURIComponent(match[1]) : null
            },
            choose(value) {
                document.cookie = 'cookie_consent=' + value + '; max-age=' + 60 * 60 * 24 * 180 + '; path=/; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '')
                this.open = false
                window.dispatchEvent(new CustomEvent('cookie-consent-changed', { detail: { choice: value } }))
            },
        }"
        x-on:open-cookie-consent.window="open = true"
        x-on:keydown.escape.window="if (open && read() !== null) open = false"
        x-show="open"
        x-cloak
        style="display: none"
        class="fixed inset-0 z-[100] flex items-end justify-center bg-black/50 p-4 sm:items-center"
        data-test="cookie-consent"
    >
        <div
            role="dialog"
            aria-modal="true"
            aria-labelledby="cookie-consent-title"
            aria-describedby="cookie-consent-text"
            class="w-full max-w-lg rounded-xl border border-zinc-200 bg-white p-6 shadow-xl dark:border-zinc-700 dark:bg-zinc-900"
        >
            <h2 id="cookie-consent-title" class="text-lg font-semibold text-zinc-900 dark:text-white">{{ __('Cookies on this site') }}</h2>

            <div id="cookie-consent-text" class="mt-3 space-y-3 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300">
                <p>
                    {{ __('Essential cookies keep you signed in and protect forms. They are always on.') }}
                </p>
                <p>
                    {{ __('If you accept all cookies, this browser is also remembered for two years so the images you rate and save as favourites are still there when you come back. Without them, they are only kept until you close the browser.') }}
                </p>
                <p>
                    {{ __('Read more in the') }}
                    <a href="{{ route('cookies') }}" wire:navigate class="underline hover:text-zinc-900 dark:hover:text-white">{{ __('cookie policy') }}</a>
                    {{ __('and the') }}
                    <a href="{{ route('privacy') }}" wire:navigate class="underline hover:text-zinc-900 dark:hover:text-white">{{ __('privacy policy') }}</a>.
                </p>
            </div>

            <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                <flux:button x-on:click="choose('essential')" data-test="cookie-essential">{{ __('Essential only') }}</flux:button>
                <flux:button variant="primary" x-on:click="choose('all')" data-test="cookie-accept-all">{{ __('Accept all') }}</flux:button>
            </div>
        </div>
    </div>
@endpersist
