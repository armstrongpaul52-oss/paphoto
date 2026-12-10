<?php

use App\Models\User;
use Flux\Flux;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Users')]
class extends Component {
    use WithPagination;

    #[Locked]
    public ?int $deletingId = null;

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        return User::query()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(20);
    }

    public function toggleBlocked(int $id): void
    {
        $this->authorize('access-admin');

        $user = User::query()->findOrFail($id);

        abort_if($user->is(auth()->user()), 403);

        $user->is_blocked = ! $user->is_blocked;
        $user->save();

        Flux::toast(
            variant: 'success',
            text: $user->is_blocked ? __('User blocked.') : __('User unblocked.'),
        );
    }

    public function confirmDelete(int $id): void
    {
        $this->authorize('access-admin');

        $user = User::query()->findOrFail($id);

        abort_if($user->is(auth()->user()), 403);

        $this->deletingId = $user->getKey();

        Flux::modal('delete-user')->show();
    }

    public function delete(): void
    {
        $this->authorize('access-admin');

        $user = User::query()->findOrFail($this->deletingId);

        abort_if($user->is(auth()->user()), 403);

        DB::transaction(function () use ($user): void {
            $user->tokens()->delete();
            $user->notifications()->delete();
            $user->delete();
        });

        $this->deletingId = null;

        Flux::modal('delete-user')->close();
        Flux::toast(variant: 'success', text: __('User deleted.'));
    }
}; ?>

<section class="flex w-full flex-col gap-6">
    <div>
        <flux:heading size="xl" level="1">{{ __('Users') }}</flux:heading>

        <flux:text class="mt-1 max-w-2xl">
            {{ __('Manage registered accounts. Blocked users cannot sign in or access their account.') }}
        </flux:text>
    </div>

    <flux:table :paginate="$this->users">
        <flux:table.columns>
            <flux:table.column>{{ __('User') }}</flux:table.column>
            <flux:table.column>{{ __('Status') }}</flux:table.column>
            <flux:table.column>{{ __('Registered') }}</flux:table.column>
            <flux:table.column align="end">{{ __('Actions') }}</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->users as $user)
                <flux:table.row :key="'user-'.$user->id" data-test="user-row">
                    <flux:table.cell>
                        <div class="font-medium">{{ $user->name }}</div>
                        <div class="text-xs text-zinc-500">{{ $user->email }}</div>
                    </flux:table.cell>

                    <flux:table.cell>
                        @if ($user->is_blocked)
                            <flux:badge size="sm" color="rose">{{ __('Blocked') }}</flux:badge>
                        @else
                            <flux:badge size="sm" color="green">{{ __('Active') }}</flux:badge>
                        @endif

                        @if ($user->is_admin)
                            <flux:badge size="sm" color="sky">{{ __('Admin') }}</flux:badge>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell>{{ $user->created_at?->toDateString() }}</flux:table.cell>

                    <flux:table.cell align="end">
                        <div class="flex items-center justify-end gap-1">
                            <flux:button
                                size="sm"
                                variant="ghost"
                                wire:click="toggleBlocked({{ $user->id }})"
                                :disabled="$user->is(auth()->user())"
                                :aria-label="$user->is_blocked ? __('Unblock :name', ['name' => $user->name]) : __('Block :name', ['name' => $user->name])"
                            >
                                {{ $user->is_blocked ? __('Unblock') : __('Block') }}
                            </flux:button>

                            <flux:button
                                size="sm"
                                variant="ghost"
                                icon="trash"
                                wire:click="confirmDelete({{ $user->id }})"
                                :disabled="$user->is(auth()->user())"
                                :aria-label="__('Delete :name', ['name' => $user->name])"
                            />
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="4" class="py-8 text-center text-zinc-500">
                        {{ __('No registered users yet.') }}
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <flux:modal name="delete-user" class="min-w-[22rem]">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ __('Delete this user?') }}</flux:heading>

                <flux:text class="mt-2">
                    {{ __('This permanently deletes the account, its API tokens, and its notifications. This cannot be undone.') }}
                </flux:text>
            </div>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>

                <flux:button variant="danger" wire:click="delete" data-test="confirm-delete-user-button">
                    {{ __('Delete') }}
                </flux:button>
            </div>
        </div>
    </flux:modal>
</section>