<?php

use App\Actions\Photos\RatePhoto;
use App\Models\User;

/**
 * The text of the Notifications link in the admin sidebar: its label, followed
 * by the unread badge when there is one.
 */
function notificationsLinkText(string $html): string
{
    $html = (string) preg_replace('/class="[^"]*"/', '', $html);

    preg_match('/admin\/notifications"[^>]*>(.*?)<\/a>/s', $html, $link);

    return trim((string) preg_replace('/\s+/', ' ', strip_tags($link[1] ?? '')));
}

test('the sidebar badge counts the unread notifications', function () {
    $this->actingAs(User::factory()->admin()->create());

    $photo = createPhoto();

    foreach ([3, 4, 5] as $stars) {
        app(RatePhoto::class)->handle(User::factory()->create(), $photo, $stars);
    }

    expect(notificationsLinkText($this->get(route('admin.dashboard'))->assertOk()->getContent()))
        ->toBe('Notifications 3');
});

test('the sidebar shows no badge once every notification has been read', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin);

    app(RatePhoto::class)->handle(User::factory()->create(), createPhoto(), 4);

    $admin->unreadNotifications()->update(['read_at' => now()]);

    expect(notificationsLinkText($this->get(route('admin.dashboard'))->assertOk()->getContent()))
        ->toBe('Notifications');
});
