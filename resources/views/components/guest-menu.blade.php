<flux:dropdown position="bottom" align="end">
    <flux:button variant="ghost" size="sm" icon="bars-2" :aria-label="__('Menu')" data-test="guest-menu-button" />

    <flux:menu>
        <flux:menu.radio.group x-data x-model="$flux.appearance">
            <flux:menu.radio value="light" icon="sun">{{ __('Light') }}</flux:menu.radio>
            <flux:menu.radio value="dark" icon="moon">{{ __('Dark') }}</flux:menu.radio>
            <flux:menu.radio value="system" icon="computer-desktop">{{ __('System') }}</flux:menu.radio>
        </flux:menu.radio.group>

        <flux:menu.separator />

        <x-menu-footer />
    </flux:menu>
</flux:dropdown>
