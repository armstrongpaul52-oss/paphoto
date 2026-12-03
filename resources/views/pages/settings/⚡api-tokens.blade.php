<?php

use Flux\Flux;
use Illuminate\Support\Collection;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('API tokens')] class extends Component {
    public string $tokenName = 'Lightroom';

    /**
     * The token that was just created. It is only ever shown once.
     */
    public ?string $newToken = null;

    /**
     * @return Collection<int, PersonalAccessToken>
     */
    #[Computed]
    public function tokens(): Collection
    {
        return auth()->user()->tokens()->latest()->get();
    }

    public function createToken(): void
    {
        $this->authorize('access-admin');

        $validated = $this->validate(['tokenName' => ['required', 'string', 'max:100']], attributes: ['tokenName' => __('name')]);

        $this->newToken = auth()->user()->createToken($validated['tokenName'])->plainTextToken;
        $this->tokenName = 'Lightroom';

        unset($this->tokens);
    }

    public function revoke(int $id): void
    {
        $this->authorize('access-admin');

        auth()->user()->tokens()->whereKey($id)->delete();

        $this->newToken = null;

        unset($this->tokens);

        Flux::toast(variant: 'success', text: __('Token revoked.'));
    }
}; ?>

<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('API tokens') }}</flux:heading>

    <x-pages::settings.layout :heading="__('API tokens')" :subheading="__('Let the Lightroom plug-in upload, edit and delete images on this site')">
        <div class="space-y-6">
            <flux:field>
                <flux:label>{{ __('Site address') }}</flux:label>

                <flux:input readonly copyable :value="url('/')" data-test="site-address"/>

                <flux:description>{{ __('Enter this address in the plug-in together with a token.') }}</flux:description>
            </flux:field>

            <form wire:submit="createToken" class="flex items-end gap-3">
                <div class="flex-1">
                    <flux:input wire:model="tokenName" :label="__('Token name')" required data-test="token-name"/>
                </div>

                <flux:button type="submit" variant="primary" data-test="create-token-button">{{ __('Create token') }}</flux:button>
            </form>

            @if ($newToken)
                <flux:callout variant="success" icon="key" data-test="new-token">
                    <flux:callout.heading>{{ __('Copy your new token now') }}</flux:callout.heading>

                    <flux:callout.text>{{ __('It is only shown once. If you lose it, revoke it and create another.') }}</flux:callout.text>

                    <div class="mt-3">
                        <flux:input readonly copyable :value="$newToken" :aria-label="__('New token')"/>
                    </div>
                </flux:callout>
            @endif

            <div class="space-y-2">
                <flux:heading>{{ __('Your tokens') }}</flux:heading>

                @forelse ($this->tokens as $token)
                    <div class="flex items-center justify-between gap-3 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700"
                         wire:key="token-{{ $token->id }}" data-test="token-row">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $token->name }}</div>

                            <div class="text-sm text-zinc-500">
                                {{ __('Created :date', ['date' => $token->created_at->format('j M Y')]) }}
                                &middot;
                                {{ $token->last_used_at ? __('Last used :time', ['time' => $token->last_used_at->diffForHumans()]) : __('Never used') }}
                            </div>
                        </div>

                        <flux:button size="sm" variant="danger" wire:click="revoke({{ $token->id }})"
                                     wire:confirm="{{ __('Revoke this token? Anything using it will stop working.') }}"
                                     data-test="revoke-token-button">
                            {{ __('Revoke') }}
                        </flux:button>
                    </div>
                @empty
                    <flux:text>{{ __('You have not created any tokens yet.') }}</flux:text>
                @endforelse
            </div>
        </div>
    </x-pages::settings.layout>
</section>
