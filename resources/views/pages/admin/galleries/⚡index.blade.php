<?php

use App\Models\Gallery;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Galleries')]
class extends Component {
    #[Locked]
    public ?int $editingId = null;

    #[Locked]
    public ?int $deletingId = null;

    public string $name = '';

    public string $code = '';

    public string $description = '';

    public string $password = '';

    public bool $removePassword = false;

    public bool $allowDownloads = false;

    #[Locked]
    public bool $hasPassword = false;

    /**
     * @return Collection<int, Gallery>
     */
    #[Computed]
    public function galleries(): Collection
    {
        return Gallery::query()->ordered()->withCount('photos')->get();
    }

    public function create(): void
    {
        $this->authorize('access-admin');

        $this->resetForm();

        Flux::modal('gallery-form')->show();
    }

    public function edit(int $id): void
    {
        $this->authorize('access-admin');

        $gallery = Gallery::query()->findOrFail($id);

        $this->resetForm();

        $this->editingId = $gallery->getKey();
        $this->name = $gallery->name;
        $this->code = $gallery->code;
        $this->description = (string)$gallery->description;
        $this->hasPassword = $gallery->isProtected();
        $this->allowDownloads = $gallery->allow_downloads;

        Flux::modal('gallery-form')->show();
    }

    /**
     * Create a gallery, or update the one being edited. The code is the prefix
     * of every image SKU, so it cannot be changed once the gallery exists.
     */
    public function save(): void
    {
        $this->authorize('access-admin');

        $this->code = Str::upper(trim($this->code));

        $validated = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => $this->editingId === null
                ? ['required', 'string', 'regex:/^[A-Z0-9]{2,6}$/', Rule::unique(Gallery::class, 'code')]
                : [],
            'description' => ['nullable', 'string', 'max:500'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
        ], [
            'code.regex' => __('Use two to six capital letters or digits, for example PEO.'),
        ]);

        if ($this->editingId === null) {
            $isProtected = filled($validated['password']);

            Gallery::query()->create([
                'name' => $validated['name'],
                'slug' => Gallery::uniqueSlug($validated['name']),
                'code' => $validated['code'],
                'description' => filled($validated['description']) ? $validated['description'] : null,
                'password' => filled($validated['password']) ? $validated['password'] : null,
                'allow_downloads' => $this->allowDownloads,
                'sort_order' => ((int)Gallery::query()->max('sort_order')) + 1,
            ]);

            Flux::toast(
                variant: 'success',
                text: $isProtected ? __('Client gallery created and protected with a password.') : __('Public gallery created.'),
            );
        } else {
            $gallery = Gallery::query()->findOrFail($this->editingId);

            $gallery->fill([
                'name' => $validated['name'],
                'description' => filled($validated['description']) ? $validated['description'] : null,
                'allow_downloads' => $this->allowDownloads,
            ]);

            if ($this->removePassword) {
                $gallery->password = null;
            } elseif (filled($validated['password'])) {
                $gallery->password = $validated['password'];
            }

            $gallery->save();

            Flux::toast(variant: 'success', text: __('Gallery updated.'));
        }

        $this->resetForm();

        Flux::modal('gallery-form')->close();
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('access-admin');

        $this->deletingId = Gallery::query()->findOrFail($id)->getKey();

        Flux::modal('delete-gallery')->show();
    }

    /**
     * A gallery can only be removed once it is empty, so no image is lost by accident.
     */
    public function delete(): void
    {
        $this->authorize('access-admin');

        $gallery = Gallery::query()->withCount('photos')->findOrFail($this->deletingId);

        Flux::modal('delete-gallery')->close();

        if ($gallery->photos_count > 0) {
            Flux::toast(variant: 'danger', text: __('Delete the images in this gallery first.'));

            return;
        }

        $gallery->delete();

        $this->deletingId = null;

        Flux::toast(variant: 'success', text: __('Gallery deleted.'));
    }

    private function resetForm(): void
    {
        $this->reset('editingId', 'name', 'code', 'description', 'password', 'removePassword', 'hasPassword', 'allowDownloads');

        $this->resetValidation();
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Galleries') }}</flux:heading>

            <flux:text class="mt-1 max-w-2xl">
                {{ __('Galleries without a password appear on the site. A gallery with a password is a client gallery: it is hidden from the menu and only opens for people who have the link and the password.') }}
            </flux:text>
        </div>

        <flux:button variant="primary" icon="plus" wire:click="create" data-test="new-gallery-button">
            {{ __('New gallery') }}
        </flux:button>
    </div>

    <flux:card>
        <flux:table>
            <flux:table.columns>
                <flux:table.column>{{ __('Gallery') }}</flux:table.column>
                <flux:table.column>{{ __('Code') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Images') }}</flux:table.column>
                <flux:table.column>{{ __('Access') }}</flux:table.column>
                <flux:table.column align="end">{{ __('Actions') }}</flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($this->galleries as $gallery)
                    <flux:table.row :key="'gallery-'.$gallery->id" data-test="gallery-row">
                        <flux:table.cell>
                            <a href="{{ route('galleries.show', $gallery) }}" wire:navigate
                               class="font-medium hover:underline">{{ $gallery->name }}</a>

                            @if (filled($gallery->description))
                                <div class="max-w-md truncate text-xs text-zinc-500">{{ $gallery->description }}</div>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell class="font-mono text-xs">{{ $gallery->code }}</flux:table.cell>

                        <flux:table.cell align="end">{{ number_format($gallery->photos_count) }}</flux:table.cell>

                        <flux:table.cell>
                            @if ($gallery->isProtected())
                                <flux:badge size="sm" color="amber"
                                            icon="lock-closed">{{ __('Client gallery') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="green" icon="globe-alt">{{ __('Public') }}</flux:badge>
                            @endif

                            @if ($gallery->allow_downloads)
                                <flux:badge size="sm" color="sky" icon="arrow-down-tray" data-test="downloads-badge">{{ __('Downloads') }}</flux:badge>
                            @endif
                        </flux:table.cell>

                        <flux:table.cell align="end">
                            <div class="flex items-center justify-end gap-1">
                                <div x-data="{ copied: false }">
                                    <flux:button
                                        size="sm"
                                        variant="ghost"
                                        icon="link"
                                        x-on:click="navigator.clipboard.writeText(@js(route('galleries.show', $gallery))); copied = true; setTimeout(() => copied = false, 2000)"
                                    >
                                        <span x-text="copied ? @js(__('Copied')) : @js(__('Copy link'))"></span>
                                    </flux:button>
                                </div>

                                <flux:button size="sm" variant="ghost" icon="pencil-square"
                                             wire:click="edit({{ $gallery->id }})"
                                             :aria-label="__('Edit :name', ['name' => $gallery->name])"/>

                                <flux:button size="sm" variant="ghost" icon="trash"
                                             wire:click="confirmDelete({{ $gallery->id }})"
                                             :aria-label="__('Delete :name', ['name' => $gallery->name])"/>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

    <flux:modal name="gallery-form" class="w-full max-w-md">
        <form wire:submit="save" class="space-y-6">
            <div>
                <flux:heading
                    size="lg">{{ $editingId === null ? __('New gallery') : __('Edit gallery') }}</flux:heading>
            </div>

            <flux:input wire:model="name" :label="__('Name')" type="text" required/>

            @if ($editingId === null)
                <flux:input
                    wire:model="code"
                    :label="__('Code')"
                    type="text"
                    maxlength="6"
                    required
                    :description="__('The start of every image SKU, for example PEO gives PEO-0001. It cannot be changed later.')"
                />
            @else
                <flux:input :label="__('Code')" type="text" :value="$code" disabled/>
            @endif

            <flux:textarea wire:model="description" :label="__('Description')" rows="3"/>

            <flux:input
                wire:model="password"
                :label="__('Password')"
                type="password"
                viewable
                autocomplete="new-password"
                :description="$editingId === null
                                    ? __('Leave empty for a public gallery. Set a password to make it a client gallery.')
                                    : ($hasPassword ? __('A password is set. Leave empty to keep it, or type a new one to replace it.') : __('No password is set. Type one to make this a client gallery.'))"
            />

            @if ($editingId !== null)
                <flux:checkbox wire:model="removePassword"
                               :label="__('Remove the password and make this gallery public')"/>
            @endif

            <flux:switch
                wire:model="allowDownloads"
                :label="__('Allow downloads')"
                :description="__('Visitors can download the images of this gallery. When off, right-click and drag are blocked and a copyright message is shown.')"
            />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary"
                             data-test="save-gallery-button">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="delete-gallery" class="min-w-[22rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete this gallery?') }}</flux:heading>

                <flux:text
                    class="mt-2">{{ __('Only empty galleries can be deleted. This cannot be undone.') }}</flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" wire:click="delete"
                             data-test="confirm-delete-gallery-button">{{ __('Delete') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</section>
