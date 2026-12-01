<?php

use App\Models\Gallery;
use App\Support\GalleryAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

new #[Layout('layouts::public')] class extends Component {
    #[Locked]
    public Gallery $gallery;

    public string $password = '';

    public function mount(Gallery $gallery): void
    {
        $this->gallery = $gallery;
    }

    /**
     * Whether this visitor may see the images: open galleries, administrators,
     * and visitors who have entered the password of a client gallery.
     */
    #[Computed]
    public function canView(): bool
    {
        return app(GalleryAccess::class)->canView($this->gallery, Auth::user());
    }

    /**
     * Unlock a password protected client gallery for the rest of this session.
     */
    public function unlock(GalleryAccess $access): void
    {
        $this->resetErrorBag();

        $key = 'gallery-unlock:'.$this->gallery->getKey().'|'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('password', __('Too many attempts. Please try again in :seconds seconds.', [
                'seconds' => RateLimiter::availableIn($key),
            ]));

            return;
        }

        $this->validate(['password' => ['required', 'string']]);

        if (! $access->unlock($this->gallery, $this->password)) {
            RateLimiter::hit($key, 60);

            $this->addError('password', __('That password is not correct.'));

            return;
        }

        RateLimiter::clear($key);

        $this->reset('password');

        unset($this->canView);
    }

    public function render()
    {
        return $this->view()->title($this->gallery->name);
    }
}; ?>

<div class="mx-auto max-w-7xl px-6 py-10 lg:px-8">
    <header class="mb-8 max-w-3xl">
        <h1 class="text-3xl font-semibold tracking-tight sm:text-4xl">{{ $gallery->name }}</h1>

        @if ($this->canView && filled($gallery->description))
            <flux:text class="mt-3 text-base">{{ $gallery->description }}</flux:text>
        @endif
    </header>

    @if ($this->canView)
        <livewire:photo-grid :gallery="$gallery" :key="'photo-grid-'.$gallery->id" />
    @else
        <form
            wire:submit="unlock"
            class="mx-auto flex max-w-sm flex-col gap-5 rounded-xl border border-zinc-200 p-8 dark:border-zinc-800"
        >
            <div class="flex flex-col items-center gap-2 text-center">
                <flux:icon.lock-closed class="size-8 text-zinc-400" />

                <flux:heading size="lg">{{ __('This gallery is private') }}</flux:heading>

                <flux:text>{{ __('Enter the password you were given to view these images.') }}</flux:text>
            </div>

            <flux:input
                wire:model="password"
                type="password"
                :label="__('Password')"
                viewable
                required
                autofocus
                autocomplete="off"
            />

            <flux:button type="submit" variant="primary" class="w-full" data-test="unlock-gallery-button">
                {{ __('View gallery') }}
            </flux:button>
        </form>
    @endif
</div>
