<?php

use App\Models\User;
use App\Notifications\ContactMessageReceived;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public'), Title('Contact')] class extends Component {
    public string $name = '';

    public string $email = '';

    public string $message = '';

    /**
     * Hidden field that real visitors leave empty; bots tend to fill it in.
     */
    public string $website = '';

    public bool $sent = false;

    public function mount(): void
    {
        $user = Auth::user();

        if ($user !== null) {
            $this->name = $user->name;
            $this->email = $user->email;
        }
    }

    /**
     * Send the message to the owner of the site.
     */
    public function send(): void
    {
        $this->resetErrorBag();

        $key = 'contact:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('message', __('You have sent several messages already. Please try again later.'));

            return;
        }

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ]);

        RateLimiter::hit($key, 3600);

        if (blank($this->website)) {
            Notification::send(
                User::query()->admins()->get(),
                new ContactMessageReceived($validated['name'], $validated['email'], $validated['message']),
            );
        }

        $this->reset('message', 'website');

        $this->sent = true;
    }
}; ?>

<div class="mx-auto max-w-2xl px-6 py-14 lg:px-8">
    <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Contact') }}</h1>

    <flux:text class="mt-4 text-base">
        {{ __('Send me a message and I will get back to you as soon as I can.') }}
    </flux:text>

    @if ($sent)
        <flux:callout variant="success" icon="check-circle" class="mt-8" data-test="contact-sent">
            <flux:callout.heading>{{ __('Thank you, your message has been sent.') }}</flux:callout.heading>
        </flux:callout>
    @endif

    <form wire:submit="send" class="mt-8 space-y-6">
        <flux:input wire:model="name" :label="__('Name')" type="text" required autocomplete="name" />

        <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

        <flux:textarea wire:model="message" :label="__('Message')" rows="6" required />

        <div class="hidden" aria-hidden="true">
            <label>
                {{ __('Leave this field empty') }}
                <input type="text" wire:model="website" tabindex="-1" autocomplete="off" />
            </label>
        </div>

        <flux:button type="submit" variant="primary" icon="paper-airplane" data-test="send-contact-button">
            {{ __('Send message') }}
        </flux:button>
    </form>
</div>
