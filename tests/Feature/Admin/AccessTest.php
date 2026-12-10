<?php

use App\Models\User;
use Livewire\Livewire;

$adminRoutes = [
    'overview' => 'admin.dashboard',
    'images' => 'admin.photos.index',
    'upload' => 'admin.photos.upload',
    'galleries' => 'admin.galleries.index',
    'users' => 'admin.users.index',
    'notifications' => 'admin.notifications.index',
];

test('guests are sent to the login page for every admin screen', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
})->with($adminRoutes);

test('members cannot open any admin screen', function (string $route) {
    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertForbidden();
})->with($adminRoutes);

test('administrators can open every admin screen', function (string $route) {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route($route))
        ->assertOk();
})->with($adminRoutes);

test('blocked administrators are logged out before opening an admin screen', function () {
    $this->actingAs(User::factory()->admin()->blocked()->create())
        ->get(route('admin.users.index'))
        ->assertRedirect(route('login'));
});

test('the edit screen of an image is limited to administrators', function () {
    $photo = createPhoto();

    $this->get(route('admin.photos.edit', $photo))->assertRedirect(route('login'));

    $this->actingAs(User::factory()->create())
        ->get(route('admin.photos.edit', $photo))
        ->assertForbidden();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.photos.edit', $photo))
        ->assertOk()
        ->assertSee($photo->sku);
});

test('administrators are taken from the account page to the admin overview', function () {
    Livewire::actingAs(User::factory()->admin()->create())
        ->test('pages::dashboard')
        ->assertRedirect(route('admin.dashboard'));
});

test('the administrator is only a flag on the account and is never set from a form', function () {
    expect((new User)->getFillable())->not->toContain('is_admin')
        ->not->toContain('is_blocked');
});
