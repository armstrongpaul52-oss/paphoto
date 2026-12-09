<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());

    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register after Cloudflare verifies the challenge', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true]),
    ]);

    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'Str0ng!Passw0rd',
        'password_confirmation' => 'Str0ng!Passw0rd',
        'cf-turnstile-response' => 'valid-turnstile-token',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', ['email' => 'test@example.com']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request->isForm()
        && $request->data()['secret'] === 'test-secret-key'
        && $request->data()['response'] === 'valid-turnstile-token');
});

test('the registration screen renders a Turnstile widget', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('data-turnstile-sitekey="test-site-key"', false)
        ->assertDontSee('test-secret-key');
});

test('registration rejects missing or malformed Turnstile tokens before contacting Cloudflare', function (mixed $token, bool $includeToken, string $message) {
    Http::preventStrayRequests();

    $registrationData = [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'Str0ng!Passw0rd',
        'password_confirmation' => 'Str0ng!Passw0rd',
    ];

    if ($includeToken) {
        $registrationData['cf-turnstile-response'] = $token;
    }

    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register.store'), $registrationData)
        ->assertOk()
        ->assertSee($message);

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
})->with([
    'missing token' => [null, false, 'Please complete the bot challenge.'],
    'non-string token' => [['not', 'a', 'token'], true, 'The bot challenge response is invalid. Please try again.'],
    'oversized token' => [str_repeat('x', 2049), true, 'The bot challenge response is invalid. Please try again.'],
]);

test('registration rejects a challenge Cloudflare does not verify', function (string $errorCode) {
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
            'success' => false,
            'error-codes' => [$errorCode],
        ]),
    ]);

    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'cf-turnstile-response' => 'invalid-turnstile-token',
        ])->assertOk()
        ->assertSee('The bot challenge could not be verified. Please try again.');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
})->with([
    'invalid token' => 'invalid-input-response',
    'expired or duplicate token' => 'timeout-or-duplicate',
]);

test('registration rejects a malformed response from Cloudflare', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response('not-json'),
    ]);

    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'cf-turnstile-response' => 'valid-turnstile-token',
        ])->assertOk()
        ->assertSee('The bot challenge could not be verified. Please try again.');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});

test('registration rejects a Cloudflare service failure', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true], 503),
    ]);

    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'cf-turnstile-response' => 'valid-turnstile-token',
        ])->assertOk()
        ->assertSee('The bot challenge could not be verified. Please try again.');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});

test('registration rejects a Cloudflare connection failure', function () {
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection(),
    ]);

    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'cf-turnstile-response' => 'valid-turnstile-token',
        ])->assertOk()
        ->assertSee('The bot challenge could not be verified. Please try again.');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});

test('registration rejects the challenge when Turnstile is not configured', function () {
    config([
        'services.turnstile.site_key' => null,
        'services.turnstile.secret_key' => null,
    ]);
    Http::preventStrayRequests();

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Registration is temporarily unavailable because bot protection is not configured.')
        ->assertDontSee('data-turnstile-sitekey', false);

    $this->from(route('register'))
        ->followingRedirects()
        ->post(route('register.store'), [
            'name' => 'John Doe',
            'email' => 'test@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'cf-turnstile-response' => 'forged-turnstile-token',
        ])->assertOk()
        ->assertSee('The bot challenge could not be verified. Please try again.');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
});

test('the registration screen lists the password requirements', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('At least 12 characters, with upper and lower case letters, a number and a symbol.');
});

test('the registration screen has a control that shows and hides both passwords', function () {
    $this->get(route('register'))
        ->assertOk()
        ->assertSee('data-test="toggle-passwords"', false)
        ->assertSee('Show passwords')
        ->assertSee('Hide passwords')
        ->assertSee("x-bind:type=\"showPasswords ? 'text' : 'password'\"", false);
});

test('weak passwords are rejected at registration', function (string $password) {
    Http::preventStrayRequests();

    $response = $this->from(route('register'))->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => $password,
        'password_confirmation' => $password,
        'cf-turnstile-response' => 'unverified-token',
    ]);

    $response->assertSessionHasErrors('password');

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['email' => 'test@example.com']);
})->with([
    'too short' => 'Sh0rt!pw',
    'no capital letter' => 'str0ng!passw0rd',
    'no number' => 'Strong!Password',
    'no symbol' => 'Str0ngPassw0rds',
]);
