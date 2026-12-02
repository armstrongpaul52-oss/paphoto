<flux:dropdown position="bottom" align="start">
    <flux:sidebar.profile
        :name="auth()->user()->name"
        :initials="auth()->user()->initials()"
        icon:trailing="chevrons-up-down"
        data-test="sidebar-menu-button"
    />

    <flux:menu>
        <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
            <flux:avatar
                :name="auth()->user()->name"
                :initials="auth()->user()->initials()"
            />
            <div class="grid flex-1 text-start text-sm leading-tight">
                <flux:heading class="truncate">{{ auth()->user()->name }}</flux:heading>
                <flux:text class="truncate">{{ auth()->user()->email }}</flux:text>
            </div>
        </div>
        <flux:menu.separator />
        <flux:menu.radio.group>
            @can('access-admin')
                <flux:menu.item :href="route('admin.dashboard')" icon="squares-2x2" wire:navigate>
                    {{ __('Admin') }}
                </flux:menu.item>
            @endcan

            <flux:menu.item :href="route('favorites')" icon="heart" wire:navigate>
                {{ __('Favourites') }}
            </flux:menu.item>

            <flux:menu.item :href="route('profile.edit')" icon="cog" wire:navigate>
                {{ __('Settings') }}
            </flux:menu.item>
            <form method="POST" action="{{ route('logout') }}" class="w-full">
                @csrf
                <flux:menu.item
                    as="button"
                    type="submit"
                    icon="arrow-right-start-on-rectangle"
                    class="w-full cursor-pointer"
                    data-test="logout-button"
                >
                    {{ __('Log out') }}
                </flux:menu.item>
            </form>
        </flux:menu.radio.group>

        <flux:menu.separator />

        <flux:menu.radio.group x-data x-model="$flux.appearance">
            <flux:menu.radio value="light" icon="sun">{{ __('Light') }}</flux:menu.radio>
            <flux:menu.radio value="dark" icon="moon">{{ __('Dark') }}</flux:menu.radio>
            <flux:menu.radio value="system" icon="computer-desktop">{{ __('System') }}</flux:menu.radio>
        </flux:menu.radio.group>

        <flux:menu.separator />

        <x-menu-footer />
    </flux:menu>
</flux:dropdown>
