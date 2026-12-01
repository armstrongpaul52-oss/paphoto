<?php

use App\Models\Photo;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Notifications')]
class extends Component {
    use WithPagination;

    #[Computed]
    public function notifications(): LengthAwarePaginator
    {
        return Auth::user()->notifications()->paginate(15);
    }

    #[Computed]
    public function hasUnread(): bool
    {
        return Auth::user()->unreadNotifications()->exists();
    }

    /**
     * The images that still exist, so a deleted image is not linked to.
     *
     * @return list<int>
     */
    #[Computed]
    public function existingPhotoIds(): array
    {
        $ids = $this->notifications->getCollection()->pluck('data.photo_id')->filter()->all();

        return Photo::query()->whereKey($ids)->pluck('id')->map(fn(mixed $id): int => (int)$id)->all();
    }

    public function markAsRead(string $id): void
    {
        $this->authorize('access-admin');

        Auth::user()->notifications()->whereKey($id)->first()?->markAsRead();
    }

    public function markAllAsRead(): void
    {
        $this->authorize('access-admin');

        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }
}; ?>

<section class="flex w-full max-w-4xl flex-col gap-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <flux:heading size="xl" level="1">{{ __('Notifications') }}</flux:heading>

            <flux:text class="mt-1">{{ __('Ratings from visitors and messages from the contact form.') }}</flux:text>
        </div>

        @if ($this->hasUnread)
            <flux:button wire:click="markAllAsRead" icon="check" data-test="mark-all-read">
                {{ __('Mark all as read') }}
            </flux:button>
        @endif
    </div>

    @if ($this->notifications->isEmpty())
        <flux:card class="flex flex-col items-center gap-3 py-12 text-center">
            <flux:icon.bell class="size-8 text-zinc-400"/>

            <flux:heading>{{ __('Nothing to show yet') }}</flux:heading>

            <flux:text>{{ __('You will see a notification here whenever someone rates an image.') }}</flux:text>
        </flux:card>
    @else
        <div class="flex flex-col gap-3">
            @foreach ($this->notifications as $notification)
                @php
                    $data = $notification->data;
                    $isUnread = $notification->read_at === null;
                    $photoExists = in_array($data['photo_id'] ?? null, $this->existingPhotoIds, true);
                @endphp

                <flux:card
                    wire:key="notification-{{ $notification->id }}"
                    @class(['flex gap-4', 'border-s-4 border-s-sky-500' => $isUnread])
                    data-test="notification"
                >
                    @if (($data['type'] ?? null) === 'contact_message')
                        <flux:icon.envelope variant="solid" class="mt-0.5 size-6 shrink-0 text-sky-500"/>
                    @else
                        <flux:icon.star variant="solid" class="mt-0.5 size-6 shrink-0 text-amber-400"/>
                    @endif

                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="font-medium">{{ $data['message'] ?? __('Notification') }}</span>

                            @if ($isUnread)
                                <flux:badge size="sm" color="sky">{{ __('New') }}</flux:badge>
                            @endif
                        </div>

                        @if (($data['type'] ?? null) === 'contact_message')
                            <p class="mt-2 text-sm whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $data['body'] ?? '' }}</p>

                            <div class="mt-3">
                                <flux:button size="sm" icon="paper-airplane" href="mailto:{{ $data['email'] ?? '' }}">
                                    {{ __('Reply to :email', ['email' => $data['email'] ?? '']) }}
                                </flux:button>
                            </div>
                        @elseif ($photoExists)
                            <div class="mt-3">
                                <flux:button size="sm" icon="photo"
                                             :href="route('admin.photos.edit', $data['photo_id'])" wire:navigate>
                                    {{ __('View image') }}
                                </flux:button>
                            </div>
                        @endif

                        <div class="mt-2 text-xs text-zinc-500">{{ $notification->created_at->diffForHumans() }}</div>
                    </div>

                    @if ($isUnread)
                        <flux:button
                            size="sm"
                            variant="ghost"
                            icon="check"
                            wire:click="markAsRead('{{ $notification->id }}')"
                            :aria-label="__('Mark as read')"
                        />
                    @endif
                </flux:card>
            @endforeach
        </div>

        <flux:pagination :paginator="$this->notifications"/>
    @endif
</section>
