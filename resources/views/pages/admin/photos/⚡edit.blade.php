<?php

use App\Concerns\PhotoValidationRules;
use App\Models\Gallery;
use App\Models\Photo;
use App\Support\ExifReader;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Title('Edit image')]
class extends Component {
    use PhotoValidationRules;

    #[Locked]
    public Photo $photo;

    public string $title = '';

    public string $description = '';

    public string $takenAt = '';

    /**
     * The id of the gallery this image belongs to.
     */
    public string $photoGallery = '';

    /**
     * The filters of the images list this page was opened from. They decide which
     * image comes before and after this one.
     */
    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $galleryId = '';

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    public function mount(Photo $photo): void
    {
        $this->photo = $photo->load(['gallery', 'media']);

        $this->fillForm();

        if (session()->has('status')) {
            Flux::toast(variant: 'success', text: (string)session('status'));
        }
    }

    /**
     * Where this image sits in the images list, and which images are on either side of it.
     *
     * @return array{previous: int|null, next: int|null, position: int, total: int}|null
     */
    #[Computed]
    public function neighbours(): ?array
    {
        $ids = Photo::query()
            ->adminList($this->search, $this->galleryId, $this->sort)
            ->pluck('id')
            ->map(fn(mixed $id): int => (int)$id)
            ->values();

        $index = $ids->search($this->photo->getKey());

        if ($index === false) {
            return null;
        }

        return [
            'previous' => $ids->get($index - 1),
            'next' => $ids->get($index + 1),
            'position' => $index + 1,
            'total' => $ids->count(),
        ];
    }

    /**
     * @return Collection<int, Gallery>
     */
    #[Computed]
    public function galleries(): Collection
    {
        return Gallery::query()->ordered()->get(['id', 'name', 'code']);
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
        $this->persist();

        Flux::toast(variant: 'success', text: __('Image saved.'));
    }

    /**
     * Save this image and open the next one in the list.
     */
    public function saveAndNext(): void
    {
        // Look the next image up first: saving can change the title, which moves this image in a list sorted by title.
        $next = $this->neighbours['next'] ?? null;

        $this->persist();

        if ($next === null) {
            Flux::toast(variant: 'success', text: __('Image saved. This is the last image in the list.'));

            return;
        }

        session()->flash('status', __('Image saved.'));

        $this->redirectRoute('admin.photos.edit', ['photo' => $next] + $this->listQuery(), navigate: true);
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

        $this->redirectRoute('admin.photos.index', $this->listQuery(), navigate: true);
    }

    /**
     * The filters of the images list, to keep when moving to another page.
     *
     * @return array<string, string>
     */
    public function listQuery(): array
    {
        return array_filter([
            'search' => $this->search,
            'galleryId' => $this->galleryId,
            'sort' => $this->sort === 'newest' ? '' : $this->sort,
        ], fn(string $value): bool => $value !== '');
    }

    private function persist(): void
    {
        $this->authorize('access-admin');

        $validated = $this->validate($this->photoDetailRules() + [
                'takenAt' => ['nullable', 'date'],
                'photoGallery' => ['required', Rule::exists('galleries', 'id')],
            ], attributes: ['photoGallery' => __('gallery')]);

        $this->photo->update([
            'gallery_id' => (int)$validated['photoGallery'],
            'title' => $validated['title'],
            'description' => filled($validated['description']) ? $validated['description'] : null,
            'taken_at' => filled($validated['takenAt']) ? Carbon::parse($validated['takenAt']) : null,
        ]);

        $this->photo->unsetRelation('gallery')->load('gallery');
    }

    private function fillForm(): void
    {
        $this->title = $this->photo->title;
        $this->description = (string)$this->photo->description;
        $this->photoGallery = (string)$this->photo->gallery_id;
        $this->takenAt = $this->photo->taken_at?->format('Y-m-d\TH:i') ?? '';
    }
}; ?>

<section class="flex w-full max-w-6xl flex-col gap-6">
    <div>
        <flux:button variant="ghost" size="sm" icon="arrow-left" :href="route('admin.photos.index', $this->listQuery())" wire:navigate
                     class="-ms-2">
            {{ __('All images') }}
        </flux:button>

        <div class="mt-2 flex flex-wrap items-center justify-between gap-3">
            <flux:heading size="xl" level="1">{{ __('Edit image') }}</flux:heading>

            @if ($this->neighbours)
                <div class="flex items-center gap-2" data-test="photo-pager">
                    <flux:button size="sm" icon="chevron-left"
                                 :href="$this->neighbours['previous'] ? route('admin.photos.edit', ['photo' => $this->neighbours['previous']] + $this->listQuery()) : null"
                                 :disabled="$this->neighbours['previous'] === null" wire:navigate
                                 data-test="previous-photo-button">
                        {{ __('Previous') }}
                    </flux:button>

                    <flux:text class="text-sm tabular-nums" data-test="photo-position">
                        {{ __(':position of :total', ['position' => $this->neighbours['position'], 'total' => $this->neighbours['total']]) }}
                    </flux:text>

                    <flux:button size="sm" icon-trailing="chevron-right"
                                 :href="$this->neighbours['next'] ? route('admin.photos.edit', ['photo' => $this->neighbours['next']] + $this->listQuery()) : null"
                                 :disabled="$this->neighbours['next'] === null" wire:navigate
                                 data-test="next-photo-button">
                        {{ __('Next') }}
                    </flux:button>
                </div>
            @endif
        </div>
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
                <flux:input wire:model="title" :label="__('Title')" type="text" required autofocus/>

                <flux:textarea wire:model="description" :label="__('Description')" rows="4"/>

                <flux:select wire:model="photoGallery" :label="__('Gallery')" data-test="gallery-select">
                    @foreach ($this->galleries as $gallery)
                        <flux:select.option :value="$gallery->id"
                                            wire:key="photo-gallery-{{ $gallery->id }}">{{ $gallery->name }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:field>
                    <flux:label>{{ __('Date taken') }}</flux:label>

                    <flux:input wire:model="takenAt" type="datetime-local"/>

                    <flux:description>{{ __('Read from the image when it is uploaded. You can correct it here.') }}</flux:description>

                    <flux:error name="takenAt"/>
                </flux:field>

                <div class="flex flex-wrap items-center gap-3">
                    @if ($this->neighbours && $this->neighbours['next'] !== null)
                        <flux:button type="button" variant="primary" wire:click="saveAndNext"
                                     icon-trailing="arrow-right"
                                     data-test="save-and-next-button">{{ __('Save & next') }}</flux:button>

                        <flux:button type="submit" data-test="save-photo-button">{{ __('Save') }}</flux:button>
                    @else
                        <flux:button type="submit" variant="primary"
                                     data-test="save-photo-button">{{ __('Save') }}</flux:button>
                    @endif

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
