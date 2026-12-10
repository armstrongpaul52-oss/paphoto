<?php

use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Passkeys\Passkeys;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();
    $this->actingAs($this->admin);
});

test('administrators can open the users page', function () {
    $this->get(route('admin.users.index'))
        ->assertOk();
});

test('the users page shows active and blocked accounts', function () {
    $active = User::factory()->create(['name' => 'Active Member']);
    $blocked = User::factory()->blocked()->create(['name' => 'Blocked Member']);

    Livewire::test('pages::admin.users.index')
        ->assertSee($active->name)
        ->assertSee($active->email)
        ->assertSee($blocked->name)
        ->assertSee($blocked->email)
        ->assertSee('Active')
        ->assertSee('Blocked');
});

test('the users page paginates registered accounts', function () {
    $users = User::factory()->count(21)->create();

    $component = Livewire::test('pages::admin.users.index')
        ->assertDontSee($users->first()->name);

    expect($component->instance()->users->count())->toBe(20);

    $component->call('nextPage')->assertSee($users->first()->name);
});

test('administrators can block and unblock another user', function () {
    $user = User::factory()->create();

    Livewire::test('pages::admin.users.index')
        ->call('toggleBlocked', $user->id)
        ->assertHasNoErrors();

    expect($user->fresh()->is_blocked)->toBeTrue();

    Livewire::test('pages::admin.users.index')
        ->call('toggleBlocked', $user->id)
        ->assertHasNoErrors();

    expect($user->fresh()->is_blocked)->toBeFalse();
});

test('administrators cannot block or delete their own account', function () {
    Livewire::test('pages::admin.users.index')
        ->call('toggleBlocked', $this->admin->id)
        ->assertForbidden();

    Livewire::test('pages::admin.users.index')
        ->call('confirmDelete', $this->admin->id)
        ->assertForbidden();

    expect($this->admin->fresh()->is_blocked)->toBeFalse()
        ->and(User::query()->whereKey($this->admin->id)->exists())->toBeTrue();
});

test('members cannot block or delete users from the admin users page', function () {
    $target = User::factory()->create();
    $member = User::factory()->create();

    Livewire::actingAs($member)
        ->test('pages::admin.users.index')
        ->call('toggleBlocked', $target->id)
        ->assertForbidden();

    Livewire::actingAs($member)
        ->test('pages::admin.users.index')
        ->call('delete')
        ->assertForbidden();

    expect($target->fresh()->is_blocked)->toBeFalse()
        ->and(User::query()->whereKey($target->id)->exists())->toBeTrue();
});

test('administrators can delete another user and their tokens and notifications', function () {
    $user = User::factory()->create();
    $user->createToken('Lightroom');
    $notification = $user->notifications()->create([
        'id' => Str::uuid()->toString(),
        'type' => 'test-notification',
        'data' => ['message' => 'Account notice'],
    ]);

    Livewire::test('pages::admin.users.index')
        ->call('confirmDelete', $user->id)
        ->assertSet('deletingId', $user->id)
        ->call('delete')
        ->assertSet('deletingId', null)
        ->assertHasNoErrors();

    $this->assertDatabaseMissing('users', ['id' => $user->id]);
    $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $user->id]);
    $this->assertDatabaseMissing('notifications', ['id' => $notification->id]);
});

test('passkey logins are rejected for blocked accounts', function () {
    $activeUser = User::factory()->create();
    $blockedUser = User::factory()->blocked()->create();
    $activePasskey = $activeUser->passkeys()->create([
        'name' => 'Active browser',
        'credential_id' => 'active-credential',
        'credential' => [],
    ]);
    $blockedPasskey = $blockedUser->passkeys()->create([
        'name' => 'Blocked browser',
        'credential_id' => 'blocked-credential',
        'credential' => [],
    ]);

    expect(Passkeys::allowsLogin(request(), $activePasskey))->toBeTrue()
        ->and(Passkeys::allowsLogin(request(), $blockedPasskey))->toBeFalse();
});
