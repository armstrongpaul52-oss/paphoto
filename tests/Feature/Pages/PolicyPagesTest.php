<?php

use App\Models\User;
use App\Support\Visitor;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

test('the privacy policy is public', function () {
    $this->get(route('privacy'))
        ->assertOk()
        ->assertSee('Privacy policy')
        ->assertSee('Emails about new images.')
        ->assertSee('Your rights');
});

test('the cookie policy lists the cookies the site uses', function () {
    $this->get(route('cookies'))
        ->assertOk()
        ->assertSee('Cookie policy')
        ->assertSee('XSRF-TOKEN')
        ->assertSee(Visitor::COOKIE)
        ->assertSee(Visitor::CONSENT_COOKIE)
        ->assertSee(config('session.cookie'));
});

test('public pages carry the cookie dialog and the legal links', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertSee('data-test="cookie-consent"', false)
        ->assertSee('Accept all')
        ->assertSee('Essential only')
        ->assertSee(route('privacy'), false)
        ->assertSee(route('cookies'), false)
        ->assertSee('data-test="cookie-settings-link"', false);
});

test('the sign in and signed in layouts also carry the cookie dialog', function () {
    $this->get(route('login'))->assertOk()->assertSee('data-test="cookie-consent"', false);

    $this->actingAs(User::factory()->create())
        ->get(route('profile.edit'))
        ->assertOk()
        ->assertSee('data-test="cookie-consent"', false);
});

describe('the visitor cookie', function () {
    test('is only set after the visitor accepted all cookies', function () {
        request()->cookies->set(Visitor::CONSENT_COOKIE, 'all');

        $token = app(Visitor::class)->token();

        expect(Cookie::hasQueued(Visitor::COOKIE))->toBeTrue()
            ->and(Cookie::queued(Visitor::COOKIE)->getValue())->toBe($token);
    });

    test('is not set when only essential cookies were chosen', function () {
        request()->cookies->set(Visitor::CONSENT_COOKIE, 'essential');

        $first = app(Visitor::class)->token();

        expect(Cookie::hasQueued(Visitor::COOKIE))->toBeFalse()
            ->and(app(Visitor::class)->token())->toBe($first);
    });

    test('is not set before a choice was made', function () {
        app(Visitor::class)->token();

        expect(Cookie::hasQueued(Visitor::COOKIE))->toBeFalse();
    });

    test('is removed again when the visitor goes back to essential cookies only', function () {
        request()->cookies->set(Visitor::CONSENT_COOKIE, 'essential');
        request()->cookies->set(Visitor::COOKIE, (string) Str::uuid());

        app(Visitor::class)->token();

        expect(Cookie::queued(Visitor::COOKIE)->getExpiresTime())->toBeLessThan(time());
    });
});
