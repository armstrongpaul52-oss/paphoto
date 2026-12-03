<?php

use App\Models\User;
use Livewire\Livewire;

test('admins can open the API tokens page', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('api-tokens.edit'))
        ->assertOk()
        ->assertSee('API tokens')
        ->assertSee('data-test="site-address"', false);
});

test('other users cannot open the API tokens page or see its link', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('api-tokens.edit'))->assertForbidden();
    $this->get(route('profile.edit'))->assertOk()->assertDontSee(route('api-tokens.edit'));
});

test('creates a token that works against the API and is shown once', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    $component = Livewire::test('pages::settings.api-tokens')
        ->set('tokenName', 'Studio laptop')
        ->call('createToken')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-test="new-token"');

    $token = $component->get('newToken');

    expect($token)->not->toBeEmpty()
        ->and($admin->tokens()->pluck('name')->all())->toBe(['Studio laptop']);

    $this->app['auth']->forgetGuards();

    $this->withToken($token)->getJson('/api/v1/ping')->assertOk();
});

test('a token needs a name', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test('pages::settings.api-tokens')
        ->set('tokenName', '')
        ->call('createToken')
        ->assertHasErrors(['tokenName']);
});

test('revokes a token, but only the own tokens', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $mine = $admin->createToken('Mine')->accessToken;
    $theirs = $other->createToken('Theirs')->accessToken;

    $this->actingAs($admin);

    Livewire::test('pages::settings.api-tokens')
        ->call('revoke', $theirs->id)
        ->call('revoke', $mine->id);

    expect($admin->tokens()->count())->toBe(0)
        ->and($other->tokens()->count())->toBe(1);
});
