<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::public'), Title('Favourites')] class extends Component {
    //
}; ?>

<div class="mx-auto max-w-7xl px-6 py-10 lg:px-8">
    <header class="mb-8 max-w-3xl">
        <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('Your favourites') }}</h1>

        <flux:text class="mt-3 text-base">{{ __('The images you have saved with the heart.') }}</flux:text>
    </header>

    <livewire:photo-grid :favorites-only="true" />
</div>
