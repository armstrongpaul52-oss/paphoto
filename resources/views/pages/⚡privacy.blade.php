<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public'), Title('Privacy policy')] class extends Component {
}; ?>

<div class="mx-auto max-w-3xl px-6 py-14 lg:px-8">
    <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Privacy policy') }}</h1>
    <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">{{ __('Last updated: :date', ['date' => '4 December 2026']) }}</p>

    <div class="mt-8 space-y-10 leading-relaxed text-zinc-700 dark:text-zinc-300">
        <section aria-labelledby="who">
            <flux:heading id="who" size="lg">{{ __('Who is responsible for your data') }}</flux:heading>
            <p class="mt-3">
                {{ __(':name runs this website and decides how your personal data is used. To ask a question about your data, use the', ['name' => config('portfolio.name')]) }}
                <a href="{{ route('contact') }}" wire:navigate class="underline hover:text-zinc-900 dark:hover:text-white">{{ __('contact form') }}</a>.
            </p>
        </section>

        <section aria-labelledby="collect">
            <flux:heading id="collect" size="lg">{{ __('What we collect and why') }}</flux:heading>

            <ul class="mt-3 list-disc space-y-3 ps-6">
                <li>
                    <strong>{{ __('Your account.') }}</strong>
                    {{ __('When you sign up we store your name, your email address and a scrambled (hashed) version of your password. We use these to let you sign in, to keep your favourites and ratings, and to contact you about your account, such as verifying your email address or resetting your password. We do this because it is needed to give you an account.') }}
                </li>
                <li>
                    <strong>{{ __('Emails about new images.') }}</strong>
                    {{ __('Only if you tick the box when you sign up, or later in your profile settings, we email you when new images are added. We do this because you asked us to. Every email has an unsubscribe link, and you can switch it off in your profile settings at any time. We send one email for a batch of new images, never one per image.') }}
                </li>
                <li>
                    <strong>{{ __('Ratings and favourites.') }}</strong>
                    {{ __('The star ratings you give and the images you save are stored with your account. If you are not signed in they are stored against a random identifier for your browser instead, and they are moved to your account if you sign in or sign up. We use them to show you your favourites and to see which images people like.') }}
                </li>
                <li>
                    <strong>{{ __('Messages you send.') }}</strong>
                    {{ __('The name, email address and message you type into the contact form are emailed to the site owner so a reply is possible. A copy also stays in the site owner\'s notifications on this website until it is deleted.') }}
                </li>
                <li>
                    <strong>{{ __('Technical data.') }}</strong>
                    {{ __('Our hosting provider records technical information such as your IP address and the pages you request in server logs, to keep the site secure and working. The contact form also uses your IP address briefly to limit how many messages one person can send.') }}
                </li>
                <li>
                    <strong>{{ __('Cookies.') }}</strong>
                    {{ __('Details of the cookies the site uses are in the') }}
                    <a href="{{ route('cookies') }}" wire:navigate class="underline hover:text-zinc-900 dark:hover:text-white">{{ __('cookie policy') }}</a>.
                </li>
            </ul>

            <p class="mt-3">
                {{ __('We do not sell your data, we do not use it for advertising and we do not use analytics or tracking tools.') }}
            </p>
        </section>

        <section aria-labelledby="share">
            <flux:heading id="share" size="lg">{{ __('Who we share it with') }}</flux:heading>
            <p class="mt-3">
                {{ __('Your data is processed on our behalf by the companies that host the website and its database and that deliver its emails. They may only use it to provide those services. We share your data with others only if the law requires it.') }}
            </p>
        </section>

        <section aria-labelledby="keep">
            <flux:heading id="keep" size="lg">{{ __('How long we keep it') }}</flux:heading>
            <p class="mt-3">
                {{ __('We keep your account details, ratings and favourites until you delete your account. Server logs are kept by our hosting provider for a short period only. You can delete your account yourself in your profile settings, which removes your account details and your saved activity.') }}
            </p>
        </section>

        <section aria-labelledby="rights">
            <flux:heading id="rights" size="lg">{{ __('Your rights') }}</flux:heading>
            <p class="mt-3">
                {{ __('You can ask to see the personal data we hold about you, to have it corrected or deleted, to restrict or object to how we use it, and to receive a copy of it. You can change your name, email address and email preferences in your profile settings, and delete your account there too. For anything else, use the contact form. If you are unhappy with how we handle your data, you can complain to your data protection authority, which in the United Kingdom is the Information Commissioner\'s Office.') }}
            </p>
        </section>

        <section aria-labelledby="children">
            <flux:heading id="children" size="lg">{{ __('Children') }}</flux:heading>
            <p class="mt-3">
                {{ __('This website is not aimed at children and accounts are meant for people aged 16 and over.') }}
            </p>
        </section>

        <section aria-labelledby="changes">
            <flux:heading id="changes" size="lg">{{ __('Changes to this policy') }}</flux:heading>
            <p class="mt-3">
                {{ __('If we change how we use your data we will update this page and its date.') }}
            </p>
        </section>
    </div>
</div>
