<?php

use App\Concerns\PhotoValidationRules;
use App\Models\Photo;
use App\Support\ExifReader;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Edit image')]
class extends Component {
    use PhotoValidationRules;

    #[Locked]
    public Photo $photo;

    public string $title = '';

    public string $description = '';

    public string $takenAt = '';

    public function mount(Photo $photo): void
    {
        $this->photo = $photo->load(['gallery', 'media']);

        $this->fillForm();
    }

    /**
     * @return array{views: int, ratings: int, average: float|null, favorites: int}
     */
    #[Computed]
    public function stats(): array
    {
        $average = $this->photo->ratings()->avg('stars');

        return [
            'views' => $this->photo->views_count,
            'ratings' => $this->photo->ratings()->count(),
            'average' => $average === null ? null : round((float)$average, 1),
            'favorites' => $this->photo->favoritedBy()->count() + $this->photo->visitorFavorites()->count(),
        ];
    }

    public function save(): void
    {
        $this->authorize('access-admin');

        $validated = $this->validate($this->photoDetailRules() + [
                'takenAt' => ['nullable', 'date'],
            ]);

        $this->photo->update([
            'title' => $validated['title'],
            'description' => filled($validated['description']) ? $validated['description'] : null,
            'taken_at' => filled($validated['takenAt']) ? Carbon::parse($validated['takenAt']) : null,
        ]);

        Flux::toast(variant: 'success', text: __('Image saved.'));
    }

    /**
     * Read the date and camera settings from the stored image again.
     */
    public function refreshExif(ExifReader $reader): void
    {
        $this->authorize('access-admin');

        $media = $this->photo->getFirstMedia(Photo::COLLECTION);

        abort_if($media === null, 404);

        $path = (string)tempnam(sys_get_temp_dir(), 'exif-');

        try {
            $target = fopen($path, 'wb');
            stream_copy_to_stream($media->stream(), $target);
            fclose($target);

            $exif = $reader->read($path);
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }

        if ($exif->takenAt === null && $exif->details === []) {
            Flux::toast(variant: 'warning', text: __('No date or camera details were found in this image.'));

            return;
        }

        $this->photo->update([
            'taken_at' => $exif->takenAt ?? $this->photo->taken_at,
            'exif' => $exif->details === [] ? $this->photo->exif : $exif->details,
        ]);

        $this->fillForm();

        Flux::toast(variant: 'success', text: __('Date and camera details read from the image.'));
    }

    public function delete(): void
    {
        $this->authorize('access-admin');

        $this->photo->delete();

        session()->flash('status', __('Image deleted.'));

        $this->redirectRoute('admin.photos.index', navigate: true);
    }

    private function fillForm(): void
    {
        $this->title = $this->photo->title;
        $this->description = (string)$this->photo->description;
        $this->takenAt = $this->photo->taken_at?->format('Y-m-d\TH:i') ?? '';
    }
}; ?>

<section class="flex w-full max-w-6xl flex-col gap-6">
    <div>
        <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('admin.photos.index')" wire:navigate
                     class="-ms-2">
            {{ __('All images') }}
        </flux:button>

        <flux:heading size="xl" level="1" class="mt-2">{{ __('Edit image') }}</flux:heading>
    </div>

    <div class="grid gap-8 lg:grid-cols-2">
        <div class="space-y-4">
            <img
                src="{{ $photo->largeUrl() }}"
                alt="{{ $photo->title }}"
                class="w-full rounded-lg bg-zinc-200 object-contain dark:bg-zinc-800"
                style="aspect-ratio: {{ $photo->aspectRatio() }}"
            />

            <flux:card class="space-y-3 text-sm" data-test="photo-facts">
                <div class="flex justify-between gap-4">
                    <span class="text-zinc-500">{{ __('SKU') }}</span>
                    <span class="font-mono">{{ $photo->sku }}</span>
                </div>

                <div class="flex justify-between gap-4">
                    <span class="text-zinc-500">{{ __('Gallery') }}</span>
                    <span>{{ $photo->gallery->name }}</span>
                </div>

                <div class="flex justify-between gap-4">
                    <span class="text-zinc-500">{{ __('Added') }}</span>
                    <span>{{ $photo->created_at->format('j M Y, H:i') }}</span>
                </div>

                <div class="flex justify-between gap-4">
                    <span class="text-zinc-500">{{ __('Views') }}</span>
                    <span>{{ number_format($this->stats['views']) }}</span>
                </div>

                <div class="flex justify-between gap-4">
                    <span class="text-zinc-500">{{ __('Rating') }}</span>
                    <span>
                        @if ($this->stats['ratings'] > 0)
                            <span class="text-amber-500">★</span> {{ number_format($this->stats['average'], 1) }}
                            <span class="text-zinc-500">({{ $this->stats['ratings'] }})</span>
                        @else
                            {{ __('Not rated yet') }}
                        @endif
                    </span>
                </div>

                <div class="flex justify-between gap-4">
                    <span class="text-zinc-500">{{ __('Saved as favourite') }}</span>
                    <span>{{ number_format($this->stats['favorites']) }}</span>
                </div>
            </flux:card>

            @if ($photo->exifDetails() !== [])
                <flux:card class="space-y-3 text-sm" data-test="photo-exif">
                    <flux:heading>{{ __('Camera details') }}</flux:heading>

                    @foreach ($photo->exifDetails() as $label => $value)
                        <div class="flex justify-between gap-4">
                            <span class="text-zinc-500">{{ $label }}</span>
                            <span class="text-end">{{ $value }}</span>
                        </div>
                    @endforeach
                </flux:card>
            @endif
        </div>

        <div class="space-y-6">
            <form wire:submit="save" class="space-y-6">
                <flux:input wire:model="title" :label="__('Title')" type="text" required/>

                <flux:textarea wire:model="description" :label="__('Description')" rows="4"/>

                <flux:field>
                    <flux:label>{{ __('Date taken') }}</flux:label>

                    <flux:input wire:model="takenAt" type="datetime-local"/>

                    <flux:description>{{ __('Read from the image when it is uploaded. You can correct it here.') }}</flux:description>

                    <flux:error name="takenAt"/>
                </flux:field>

                <div class="flex flex-wrap items-center gap-3">
                    <flux:button type="submit" variant="primary"
                                 data-test="save-photo-button">{{ __('Save') }}</flux:button>

                    <flux:button wire:click="refreshExif" icon="arrow-path" data-test="refresh-exif-button">
                        {{ __('Read date from image') }}
                    </flux:button>
                </div>
            </form>

            <flux:separator/>

            <div>
                <flux:heading>{{ __('Delete image') }}</flux:heading>

                <flux:text
                    class="mt-1">{{ __('Removes the image and its ratings. This cannot be undone.') }}</flux:text>

                <flux:modal.trigger name="delete-photo">
                    <flux:button variant="danger" icon="trash" class="mt-3"
                                 data-test="delete-photo-button">{{ __('Delete image') }}</flux:button>
                </flux:modal.trigger>
            </div>
        </div>
    </div>

    <flux:modal name="delete-photo" class="min-w-[22rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete this image?') }}</flux:heading>

                <flux:text
                    class="mt-2">{{ __('The image, its ratings and its place in the favourites of visitors are removed. This cannot be undone.') }}</flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" wire:click="delete"
                             data-test="confirm-delete-button">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
