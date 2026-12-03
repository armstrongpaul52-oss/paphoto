<?php

use App\Actions\Photos\StorePhoto;
use App\Concerns\PhotoValidationRules;
use App\Models\Gallery;
use App\Models\Photo;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Spatie\LivewireFilepond\WithFilePond;

new #[Title('Upload images')]
class extends Component {
    use PhotoValidationRules;
    use WithFilePond;

    public string $galleryId = '';

    /**
     * The images dropped on the upload area, waiting to be added to the gallery.
     *
     * @var array<int, mixed>
     */
    public array $files = [];

    /**
     * The ids of the images added in this session.
     *
     * @var list<int>
     */
    #[Locked]
    public array $created = [];

    /**
     * The names of the files that could not be added.
     *
     * @var list<string>
     */
    #[Locked]
    public array $failed = [];

    #[Locked]
    public int $total = 0;

    #[Locked]
    public bool $processing = false;

    /**
     * The title and description of each image added, keyed by image id.
     *
     * @var array<int, array{title: string, description: string}>
     */
    public array $details = [];

    public function mount(): void
    {
        $this->galleryId = (string)(Gallery::query()->ordered()->value('id') ?? '');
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
     * @return Collection<int, Photo>
     */
    #[Computed]
    public function createdPhotos(): Collection
    {
        return Photo::query()->with(['gallery', 'media'])->whereKey($this->created)->orderBy('id')->get();
    }

    /**
     * Called by the upload area once for every file that has arrived, with the
     * name the file was stored under. An unsuitable file is refused straight
     * away, instead of when the form is submitted.
     */
    public function validateUploadedFile(string $response = ''): bool
    {
        $file = collect($this->files)->first(
            fn(TemporaryUploadedFile $file): bool => $file->getFilename() === $response,
        );

        if ($file === null) {
            return false;
        }

        if (Validator::make(['file' => $file], ['file' => $this->uploadedPhotoRules()])->passes()) {
            return true;
        }

        $file->delete();

        $this->files = array_values(array_filter(
            $this->files,
            fn(TemporaryUploadedFile $other): bool => $other->getFilename() !== $response,
        ));

        $this->addError('files', __('Only JPEG, PNG or WebP images up to :size MB can be added.', [
            'size' => (int)(config('portfolio.uploads.max_size_kb') / 1024),
        ]));

        return false;
    }

    /**
     * Add the next image to the gallery. While images remain, the method calls
     * itself again from the browser, so every image gets its own request and a
     * large camera file never runs into the time or memory limit of the server.
     */
    public function save(StorePhoto $storePhoto): void
    {
        $this->authorize('access-admin');

        $this->resetErrorBag();

        $this->validate(['galleryId' => ['required', Rule::exists(Gallery::class, 'id')]], attributes: ['galleryId' => __('gallery')]);

        if ($this->files === []) {
            if ($this->processing) {
                $this->finish();
            } elseif ($this->created === [] && $this->failed === []) {
                $this->addError('files', __('Add at least one image first.'));
            }

            return;
        }

        if (!$this->processing) {
            $this->processing = true;
            $this->total = count($this->files);
            $this->created = [];
            $this->failed = [];
            $this->details = [];
        }

        $gallery = Gallery::query()->findOrFail((int)$this->galleryId);

        $file = array_shift($this->files);

        try {
            $photo = $storePhoto->handle($gallery, $file);

            $this->created[] = $photo->getKey();
            $this->details[$photo->getKey()] = ['title' => $photo->title, 'description' => ''];
        } catch (ValidationException $exception) {
            $this->failed[] = $file->getClientOriginalName();

            if (array_key_exists('gallery', $exception->errors())) {
                $this->addError('files', (string)$exception->errors()['gallery'][0]);

                foreach ($this->files as $remaining) {
                    $this->failed[] = $remaining->getClientOriginalName();
                    $remaining->delete();
                }

                $this->files = [];
            }
        } catch (Throwable $exception) {
            report($exception);

            $this->failed[] = $file->getClientOriginalName();
        }

        $file->delete();

        if ($this->files !== []) {
            $this->js('$wire.save()');

            return;
        }

        $this->finish();
    }

    public function saveDetails(): void
    {
        $this->authorize('access-admin');

        $this->details = array_intersect_key($this->details, array_flip($this->created));

        $this->validate($this->photoDetailRules('details.*.'));

        foreach ($this->details as $id => $detail) {
            Photo::query()->whereKey($id)->update([
                'title' => $detail['title'],
                'description' => filled($detail['description']) ? $detail['description'] : null,
            ]);
        }

        Flux::toast(variant: 'success', text: __('Details saved.'));
    }

    public function startOver(): void
    {
        $this->reset('created', 'failed', 'details', 'total');
        $this->resetErrorBag();
    }

    private function finish(): void
    {
        // The files are already gone from the list, and the review that follows
        // replaces the drop zone. The drop zone is deliberately not reset: that
        // makes the browser send a removal request for every uploaded file just
        // as the review is drawn, which breaks the page for larger batches.
        $this->processing = false;

        if ($this->created !== []) {
            Flux::toast(variant: 'success', text: trans_choice(':count image added.|:count images added.', count($this->created)));
        }

        if ($this->failed !== []) {
            Flux::toast(variant: 'danger', text: trans_choice(':count image could not be added.|:count images could not be added.', count($this->failed)));
        }
    }
}; ?>

<section class="flex w-full max-w-5xl flex-col gap-6">
    {{-- Not the @filepondScripts directive: it builds absolute URLs while the view is compiled, so the cached page would keep pointing at the address that was configured at that moment. --}}
    @php
        $filepondVersion = \Composer\InstalledVersions::getPrettyVersion('spatie/livewire-filepond');
    @endphp
    <link rel="stylesheet" type="text/css"
          href="{{ route('livewire-filepond.styles', absolute: false) }}?v={{ $filepondVersion }}">
    <script type="module" src="{{ route('livewire-filepond.scripts', absolute: false) }}?v={{ $filepondVersion }}"
            data-navigate-once defer data-navigate-track></script>

    <div>
        <flux:heading size="xl" level="1">{{ __('Upload images') }}</flux:heading>

        <flux:text class="mt-1">
            {{ __('Add one image or many at once. The date the photo was taken is read from the image automatically, and every image gets a SKU made of the gallery code and four digits.') }}
        </flux:text>
    </div>

    @if ($this->galleries->isEmpty())
        <flux:callout variant="warning" icon="exclamation-triangle">
            <flux:callout.heading>{{ __('Create a gallery first') }}</flux:callout.heading>
            <flux:callout.text>
                {{ __('Images are added to a gallery.') }}
                <flux:callout.link :href="route('admin.galleries.index')"
                                   wire:navigate>{{ __('Go to galleries') }}</flux:callout.link>
            </flux:callout.text>
        </flux:callout>
    @elseif (! $processing && ($created !== [] || $failed !== []))
        <flux:card wire:key="upload-review" class="space-y-6" data-test="review">
            <div>
                <flux:heading size="lg" level="2">
                    {{ $created === [] ? __('No images were added') : trans_choice(':count image added|:count images added', count($created)) }}
                </flux:heading>

                @if ($created !== [])
                    <flux:text
                        class="mt-1">{{ __('Give each image a title and a description. They are shown with the image on the site.') }}</flux:text>
                @endif
            </div>

            @if ($failed !== [])
                <flux:callout variant="danger" icon="exclamation-triangle">
                    <flux:callout.heading>{{ __('These files could not be added') }}</flux:callout.heading>
                    <flux:callout.text>{{ implode(', ', $failed) }}</flux:callout.text>
                </flux:callout>
            @endif

            @error('files')
            <flux:callout variant="danger" icon="exclamation-triangle">
                <flux:callout.heading>{{ $message }}</flux:callout.heading>
            </flux:callout>
            @enderror

            @if ($created === [])
                <div class="flex flex-wrap items-center gap-3">
                    <flux:button wire:click="startOver" variant="primary"
                                 icon="arrow-up-tray">{{ __('Try again') }}</flux:button>

                    <flux:button variant="ghost" :href="route('admin.photos.index')"
                                 wire:navigate>{{ __('All images') }}</flux:button>
                </div>
            @else
                <form wire:submit="saveDetails" class="space-y-6">
                    @foreach ($this->createdPhotos as $photo)
                        <div wire:key="created-{{ $photo->id }}" class="flex flex-col gap-4 sm:flex-row"
                             data-test="created-photo">
                            <img src="{{ $photo->thumbUrl() }}" alt=""
                                 class="aspect-4/3 w-full rounded-lg object-cover sm:w-48"/>

                            <div class="grid flex-1 gap-3">
                                <div class="flex flex-wrap items-center gap-2 text-xs text-zinc-500">
                                    <flux:badge size="sm" class="font-mono">{{ $photo->sku }}</flux:badge>

                                    @if ($photo->taken_at)
                                        <span>{{ __('Taken :date', ['date' => $photo->taken_at->format('j M Y, H:i')]) }}</span>
                                    @else
                                        <span>{{ __('No date found in the image') }}</span>
                                    @endif
                                </div>

                                <flux:input wire:model="details.{{ $photo->id }}.title" :label="__('Title')" type="text"
                                            required/>

                                <flux:textarea wire:model="details.{{ $photo->id }}.description"
                                               :label="__('Description')" rows="2"/>
                            </div>
                        </div>
                    @endforeach

                    <div class="flex flex-wrap items-center gap-3">
                        <flux:button type="submit" variant="primary" icon="check"
                                     data-test="save-details-button">{{ __('Save details') }}</flux:button>

                        <flux:button wire:click="startOver"
                                     icon="arrow-up-tray">{{ __('Upload more images') }}</flux:button>

                        <flux:button variant="ghost" :href="route('admin.photos.index')"
                                     wire:navigate>{{ __('All images') }}</flux:button>
                    </div>
                </form>
            @endif
        </flux:card>
    @else
        @php
            $placeholder = __('Drag & drop your photos here, or').' <span class="filepond--label-action">'.__('browse').'</span>';
        @endphp

        <flux:card wire:key="upload-dropzone" class="space-y-6">
            <flux:field>
                <flux:label>{{ __('Gallery') }}</flux:label>

                <flux:select wire:model="galleryId" :disabled="$processing">
                    @foreach ($this->galleries as $gallery)
                        <flux:select.option :value="$gallery->id"
                                            wire:key="upload-gallery-{{ $gallery->id }}">{{ $gallery->name }} ({{ $gallery->code }})</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:error name="galleryId"/>
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Images') }}</flux:label>

                <div @class(['pointer-events-none opacity-60' => $processing])>
                    <x-filepond::upload
                        wire:model="files"
                        multiple
                        :placeholder="$placeholder"
                        accepted-file-types="image/jpeg, image/png, image/webp"
                        :allow-image-transform="false"
                        :allow-image-resize="false"
                        :allow-image-crop="false"
                        max-file-size="{{ (int) (config('portfolio.uploads.max_size_kb') / 1024) }}MB"
                    />
                </div>

                <flux:error name="files"/>
            </flux:field>

            @if ($processing)
                @php
                    $done = count($created) + count($failed);
                    $percent = $total > 0 ? (int) round($done / $total * 100) : 0;
                @endphp

                {{-- Every image is added by its own request, and the next one is only asked for when the previous one is answered. When the server is briefly overloaded (503) or the connection drops, the chain would stop for good, so a failed request is repeated a few times. --}}
                <div
                    class="space-y-2"
                    data-test="progress"
                    x-data="{
                        retries: 0,
                        stalled: false,
                        stop: null,
                        init() {
                            this.stop = this.$wire.$interceptAction('save', ({ onSuccess, onError, onFailure }) => {
                                onSuccess(() => {
                                    this.retries = 0
                                    this.stalled = false
                                })

                                onError(({ response, preventDefault }) => {
                                    if (response.status < 500 && response.status !== 429) return

                                    if (this.retry()) preventDefault()
                                })

                                onFailure(() => this.retry())
                            })
                        },
                        retry() {
                            if (this.retries >= 4) {
                                this.stalled = true

                                return false
                            }

                            this.retries++

                            setTimeout(() => this.$wire.save(), this.retries * 2000)

                            return true
                        },
                        destroy() {
                            this.stop?.()
                        },
                    }"
                >
                    <div class="h-2 overflow-hidden rounded-full bg-zinc-200 dark:bg-zinc-700">
                        <div class="h-full rounded-full bg-sky-500 transition-all" style="width: {{ $percent }}%"></div>
                    </div>

                    <flux:text
                        class="text-sm">{{ __('Adding images: :done of :total', ['done' => $done, 'total' => $total]) }}</flux:text>

                    <flux:text x-show="retries > 0 && ! stalled" x-cloak class="text-sm text-amber-600 dark:text-amber-400">
                        {{ __('The server is busy. Trying again…') }}
                    </flux:text>

                    <flux:text x-show="stalled" x-cloak class="text-sm text-red-600 dark:text-red-400" data-test="upload-stalled">
                        {{ __('The server is not responding. Reload the page and check the images list before trying again.') }}
                    </flux:text>
                </div>
            @else
                <flux:button variant="primary" icon="arrow-up-tray" wire:click="save" data-test="add-images-button">
                    {{ __('Add to gallery') }}
                </flux:button>
            @endif
        </flux:card>
    @endif
</section>
