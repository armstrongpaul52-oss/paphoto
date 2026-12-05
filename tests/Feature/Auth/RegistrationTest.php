<?php

use Laravel\Fortify\Features;

beforeEach(function () {
    $this->skipUnlessFortifyHas(Features::registration());
});

test('registration screen can be rendered', function () {
    $response = $this->get(route('register'));

    $response->assertOk();
});

test('new users can register', function () {
    $response = $this->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => 'Str0ng!Passw0rd',
        'password_confirmation' => 'Str0ng!Passw0rd',
    ]);

    $response->assertSessionHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticated();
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
    $response = $this->from(route('register'))->post(route('register.store'), [
        'name' => 'John Doe',
        'email' => 'test@example.com',
        'password' => $password,
        'password_confirmation' => $password,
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
