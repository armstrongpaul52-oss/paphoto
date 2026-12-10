<x-layouts::auth :title="__('Register')">
    <div class="flex flex-col gap-6">
        <x-auth-header :title="__('Create an account')" :description="__('Enter your details below to create your account')" />

        <!-- Session Status -->
        <x-auth-session-status class="text-center" :status="session('status')" />

        <form method="POST" action="{{ route('register.store') }}" class="flex flex-col gap-6" x-data="{ showPasswords: false }">
            @csrf
            <!-- Name -->
            <flux:input
                name="name"
                :label="__('Name')"
                :value="old('name')"
                type="text"
                required
                autofocus
                autocomplete="name"
                :placeholder="__('Full name')"
            />

            <!-- Email Address -->
            <flux:input
                name="email"
                :label="__('Email address')"
                :value="old('email')"
                type="email"
                required
                autocomplete="email"
                placeholder="email@example.com"
            />

            <!-- Password -->
            <flux:input
                name="password"
                :label="__('Password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Password')"
                :description="__('At least 12 characters, with upper and lower case letters, a number and a symbol.')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                x-bind:type="showPasswords ? 'text' : 'password'"
            />

            <!-- Confirm Password -->
            <flux:input
                name="password_confirmation"
                :label="__('Confirm password')"
                type="password"
                required
                autocomplete="new-password"
                :placeholder="__('Confirm password')"
                passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                x-bind:type="showPasswords ? 'text' : 'password'"
            />


            <!-- Show or hide both passwords. Kept outside the fields so browser password managers cannot cover it. -->
            <div class="-mt-3 flex justify-end">
                <button
                    type="button"
                    class="cursor-pointer text-sm text-zinc-600 underline underline-offset-2 hover:text-zinc-900 dark:text-zinc-400 dark:hover:text-white"
                    x-on:click="showPasswords = ! showPasswords"
                    x-bind:aria-pressed="showPasswords.toString()"
                    data-test="toggle-passwords"
                >
                    <span x-show="! showPasswords">{{ __('Show passwords') }}</span>
                    <span x-show="showPasswords" x-cloak>{{ __('Hide passwords') }}</span>
                </button>
            </div>

            <!-- Emails about new images -->
            <flux:checkbox
                name="notify_new_photos"
                value="1"
                :checked="(bool) old('notify_new_photos')"
                :label="__('Email me when new images are added')"
                :description="__('Optional. You can unsubscribe at any time.')"
            />

            <div class="flex flex-col gap-2">
                @if (filled(config('services.turnstile.site_key')))
                    <div class="min-h-[65px]" data-turnstile-sitekey="{{ config('services.turnstile.site_key') }}"></div>
                @else
                    <p class="text-sm text-red-600 dark:text-red-400" role="alert">
                        {{ __('Registration is temporarily unavailable because bot protection is not configured.') }}
                    </p>
                @endif

                @error('cf-turnstile-response')
                    <p class="text-sm text-red-600 dark:text-red-400" role="alert">{{ $message }}</p>
                @enderror
            </div>

            <flux:text class="text-xs">
                {{ __('By creating an account you agree to how we use your data, as described in the') }}
                <flux:link :href="route('privacy')" wire:navigate>{{ __('privacy policy') }}</flux:link>
                {{ __('and the') }}
                <flux:link :href="route('cookies')" wire:navigate>{{ __('cookie policy') }}</flux:link>.
            </flux:text>

            <div class="flex items-center justify-end">
                <flux:button type="submit" variant="primary" class="w-full" data-test="register-user-button">
                    {{ __('Create account') }}
                </flux:button>
            </div>
        </form>

        <div class="space-x-1 rtl:space-x-reverse text-center text-sm text-zinc-600 dark:text-zinc-400">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link :href="route('login')" wire:navigate>{{ __('Log in') }}</flux:link>
        </div>
    </div>
</x-layouts::auth>
