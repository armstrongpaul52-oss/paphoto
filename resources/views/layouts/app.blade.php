<x-layouts::app.sidebar :title="$title ?? null" :unread="$unreadNotificationCount ?? 0">
    <flux:main>
        {{ $slot }}
    </flux:main>
</x-layouts::app.sidebar>
