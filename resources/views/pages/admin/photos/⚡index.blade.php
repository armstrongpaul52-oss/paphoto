<?php

use App\Models\Gallery;
use App\Models\Photo;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Images')]
class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $galleryId = '';

    #[Url(except: 'newest')]
    public string $sort = 'newest';

    /**
     * The ids of the images ticked in the table.
     *
     * @var list<string>
     */
    public array $selected = [];

    public bool $selectPage = false;

    /**
     * The id of the gallery the ticked images are moved to.
     */
    public string $moveToGalleryId = '';

    #[Locked]
    public ?int $deletingId = null;

    public function mount(): void
    {
        if (session()->has('status')) {
            Flux::toast(variant: 'success', text: (string)session('status'));
        }
    }

    public function updatedSearch(): void
    {
        $this->filtersChanged();
    }

    public function updatedGalleryId(): void
    {
        $this->filtersChanged();
    }

    public function updatedSort(): void
    {
        $this->filtersChanged();
    }

    public function updatedSelectPage(bool $checked): void
    {
        $this->selected = $checked
            ? $this->photos->pluck('id')->map(fn(mixed $id): string => (string)$id)->all()
            : [];
    }

    /**
     * @return Collection<int, Gallery>
     */
    #[Computed]
    public function galleries(): Collection
    {
        return Gallery::query()->ordered()->get(['id', 'name', 'code']);
    }

    #[Computed]
    public function photos(): LengthAwarePaginator
    {
        return Photo::query()
            ->with(['gallery', 'media'])
            ->adminList($this->search, $this->galleryId, $this->sort)
            ->paginate(20);
    }

    /**
     * The current filters, so that the edit page can step through the images in the same order.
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

    public function confirmDelete(int $id): void
    {
        $this->authorize('access-admin');

        $this->deletingId = Photo::query()->findOrFail($id)->getKey();

        Flux::modal('delete-photo')->show();
    }

    public function delete(): void
    {
        $this->authorize('access-admin');

        $photo = Photo::query()->findOrFail($this->deletingId);

        $photo->delete();

        $this->deletingId = null;
        $this->selected = array_values(array_diff($this->selected, [(string)$photo->getKey()]));

        Flux::modal('delete-photo')->close();
        Flux::toast(variant: 'success', text: __('Image deleted.'));
    }

    public function confirmDeleteSelected(): void
    {
        $this->authorize('access-admin');

        if ($this->selected !== []) {
            Flux::modal('delete-selected')->show();
        }
    }

    public function deleteSelected(): void
    {
        $this->authorize('access-admin');

        $photos = Photo::query()->whereKey(array_map(intval(...), $this->selected))->get();

        $photos->each->delete();

        $this->clearSelection();
        $this->resetPage();

        Flux::modal('delete-selected')->close();
        Flux::toast(variant: 'success', text: trans_choice(':count image deleted.|:count images deleted.', $photos->count()));
    }

    public function moveSelected(): void
    {
        $this->authorize('access-admin');

        $this->validate([
            'moveToGalleryId' => ['required', Rule::exists('galleries', 'id')],
        ], attributes: ['moveToGalleryId' => __('gallery')]);

        $gallery = Gallery::query()->findOrFail((int)$this->moveToGalleryId);

        $count = Photo::query()->whereKey(array_map(intval(...), $this->selected))->update(['gallery_id' => $gallery->getKey()]);

        $this->clearSelection();
        $this->moveToGalleryId = '';

        Flux::toast(variant: 'success', text: trans_choice(':count image moved to :gallery.|:count images moved to :gallery.', $count, ['gallery' => $gallery->name]));
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectPage = false;
    }

    private function filtersChanged(): void
    {
        $this->resetPage();
        $this->clearSelection();
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Images') }}</flux:heading>

            <flux:text class="mt-1">{{ __('Find, edit and delete the images on your site.') }}</flux:text>
        </div>

        <flux:button variant="primary" icon="arrow-up-tray" :href="route('admin.photos.upload')">
            {{ __('Upload images') }}
        </flux:button>
    </div>

    <div class="flex flex-wrap items-end gap-3">
        <div class="w-full sm:w-72">
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass"
                        :placeholder="__('Search by title or SKU')" clearable/>
        </div>

        <div class="w-full sm:w-52">
            <flux:select wire:model.live="galleryId" :aria-label="__('Gallery')">
                <flux:select.option value="">{{ __('All galleries') }}</flux:select.option>

                @foreach ($this->galleries as $gallery)
                    <flux:select.option :value="$gallery->id"
                                        wire:key="filter-gallery-{{ $gallery->id }}">{{ $gallery->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="w-full sm:w-52">
            <flux:select wire:model.live="sort" :aria-label="__('Sort by')">
                <flux:select.option value="newest">{{ __('Newest first') }}</flux:select.option>
                <flux:select.option value="oldest">{{ __('Oldest first') }}</flux:select.option>
                <flux:select.option value="views">{{ __('Most viewed') }}</flux:select.option>
                <flux:select.option value="rating">{{ __('Highest rated') }}</flux:select.option>
                <flux:select.option value="title">{{ __('Title A–Z') }}</flux:select.option>
                <flux:select.option value="sku">{{ __('SKU') }}</flux:select.option>
            </flux:select>
        </div>
    </div>

    @if (count($selected) > 0)
        <div class="flex flex-wrap items-center gap-3 rounded-lg bg-zinc-100 px-4 py-3 dark:bg-zinc-800"
             data-test="bulk-bar">
            <span
                class="text-sm font-medium">{{ trans_choice(':count image selected|:count images selected', count($selected)) }}</span>

            <div class="w-48">
                <flux:select wire:model="moveToGalleryId" size="sm" :aria-label="__('Move to gallery')"
                             data-test="move-gallery-select">
                    <flux:select.option value="">{{ __('Move to gallery…') }}</flux:select.option>

                    @foreach ($this->galleries as $gallery)
                        <flux:select.option :value="$gallery->id"
                                            wire:key="move-gallery-{{ $gallery->id }}">{{ $gallery->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:button size="sm" icon="folder-arrow-down" wire:click="moveSelected"
                         data-test="move-selected-button">
                {{ __('Move') }}
            </flux:button>

            @error('moveToGalleryId')
                <span class="text-sm text-red-600 dark:text-red-400">{{ $message }}</span>
            @enderror

            <flux:button size="sm" variant="danger" icon="trash" wire:click="confirmDeleteSelected"
                         data-test="delete-selected-button">
                {{ __('Delete selected') }}
            </flux:button>

            <flux:button size="sm" variant="ghost" wire:click="clearSelection">{{ __('Clear selection') }}</flux:button>
        </div>
    @endif

    @if ($this->photos->isEmpty())
        <flux:card class="flex flex-col items-center gap-3 py-12 text-center">
            <flux:icon.photo class="size-8 text-zinc-400"/>

            <flux:heading>{{ filled($search) || $galleryId !== '' ? __('No images match your search') : __('No images yet') }}</flux:heading>

            @if (blank($search) && $galleryId === '')
                <flux:text>{{ __('Upload your first images to fill the galleries.') }}</flux:text>

                <flux:button variant="primary" icon="arrow-up-tray"
                             :href="route('admin.photos.upload')">{{ __('Upload images') }}</flux:button>
            @endif
        </flux:card>
    @else
        <flux:table :paginate="$this->photos">
            <flux:table.columns>
                <flux:table.column class="w-10">
                    <flux:checkbox wire:model.live="selectPage" :aria-label="__('Select all images on this page')"/>
                </flux:table.column>
                <flux:table.column>{{ __('Image') }}</flux:table.column>
                <flux:table.column>{{ __('SKU') }}</flux:table.column>
                <flux:table.column>{{ __('Gallery') }}</flux:table.column>
                <flux:table.column>{{ __('Taken') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Views') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Rating') }}</flux:table.column>
                <flux:table.column align="end"><span class="sr-only">{{ __('Actions') }}</span></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->photos as $photo)
                    <flux:table.row :key="$photo->id" data-test="photo-row">
                        <flux:table.cell>
                            <flux:checkbox wire:model.live="selected" value="{{ $photo->id }}"
                                           :aria-label="__('Select :title', ['title' => $photo->title])"/>
                        </flux:table.cell>

                        <flux:table.cell>
                            <a href="{{ route('admin.photos.edit', ['photo' => $photo] + $this->listQuery()) }}" wire:navigate
                               class="flex items-center gap-3">
                                <img src="{{ $photo->thumbUrl() }}" alt="" class="size-14 shrink-0 rounded object-cover"
                                     loading="lazy"/>

                                <span class="min-w-0">
                                    <span class="block max-w-xs truncate font-medium">{{ $photo->title }}</span>

                                    @if (filled($photo->description))
                                        <span
                                            class="block max-w-xs truncate text-xs text-zinc-500">{{ $photo->description }}</span>
                                    @endif
                                </span>
                            </a>
                        </flux:table.cell>

                        <flux:table.cell class="font-mono text-xs">{{ $photo->sku }}</flux:table.cell>

                        <flux:table.cell>{{ $photo->gallery->name }}</flux:table.cell>

                        <flux:table.cell
                            class="whitespace-nowrap">{{ $photo->taken_at?->format('j M Y') ?? '–' }}</flux:table.cell>

                        <flux:table.cell align="end">{{ number_format($photo->views_count) }}</flux:table.cell>

                        <flux:table.cell align="end" class="whitespace-nowrap">
                            @if ($photo->ratings_count > 0)
                                <span
                                    class="text-amber-500">★</span> {{ number_format((float) $photo->ratings_avg_stars, 1) }}
                                <span class="text-xs text-zinc-500">({{ $photo->ratings_count }})</span>
                            @else
                                –
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            <div class="flex items-center justify-end gap-1">
                                <flux:button size="sm" variant="ghost" icon="pencil-square"
                                             :href="route('admin.photos.edit', ['photo' => $photo] + $this->listQuery())" wire:navigate
                                             :aria-label="__('Edit :title', ['title' => $photo->title])"/>

                                <flux:button size="sm" variant="ghost" icon="trash"
                                             wire:click="confirmDelete({{ $photo->id }})"
                                             :aria-label="__('Delete :title', ['title' => $photo->title])"/>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    @endif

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

    <flux:modal name="delete-selected" class="min-w-[22rem]">
        <div class="space-y-6">
            <div>
                <flux:heading
                    size="lg">{{ trans_choice('Delete :count image?|Delete :count images?', count($selected)) }}</flux:heading>

                <flux:text
                    class="mt-2">{{ __('The images, their ratings and their place in the favourites of visitors are removed. This cannot be undone.') }}</flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" wire:click="deleteSelected"
                             data-test="confirm-delete-selected-button">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
