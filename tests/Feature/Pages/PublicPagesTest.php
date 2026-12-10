<?php

use App\Models\Gallery;
use App\Models\User;
use App\Notifications\ContactMessageReceived;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

test('the home page shows the site name and lists the open galleries', function () {
    $people = Gallery::factory()->create(['name' => 'People']);
    $wildlife = Gallery::factory()->create(['name' => 'Wildlife']);
    Gallery::factory()->client()->create(['name' => 'Smith Wedding']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Paul Armstrong Photography')
        ->assertSee(route('galleries.show', $people))
        ->assertSee(route('galleries.show', $wildlife))
        ->assertDontSee('Smith Wedding');
});

test('the navigation lists the open galleries but never a client gallery', function () {
    Gallery::factory()->create(['name' => 'Travel']);
    Gallery::factory()->client()->create(['name' => 'Private Family Shoot']);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('Travel')
        ->assertDontSee('Private Family Shoot');
});

test('the about page is available', function () {
    $this->get(route('about'))
        ->assertOk()
        ->assertSee('About Paul');
});

test('the about page lists social links and the equipment for each type of photography', function () {
    config()->set('portfolio.social', ['instagram' => 'https://instagram.com/example']);

    $this->get(route('about'))
        ->assertOk()
        ->assertSee('https://instagram.com/example', false)
        ->assertSeeInOrder(['Equipment', 'Wildlife', 'Canon R3 mirrorless body', 'Canon EF 500mm f/4 L II lens', 'Canon EF 100mm f/2.8 L macro lens'])
        ->assertSeeInOrder(['People &amp; portraits', 'Canon 5D Mk IV body', 'Canon EF 85mm f/1.4 L lens', 'Canon EF 70-200mm f/2.8 L II lens'], false)
        ->assertSeeInOrder(['Travel', 'Canon EF 24-70mm f/2.8 L II lens', 'Canon RF 100-500mm f/4.5-7.1 L lens']);
});

test('the appearance switch lives in the menus and not in the page footer', function () {
    $response = $this->get(route('about'))->assertOk();

    $html = $response->getContent();

    expect(substr_count($html, 'x-model="$flux.appearance"'))->toBe(2);

    $response->assertSee('data-test="guest-menu-button"', false);

    expect(strpos($html, 'data-test="appearance-switch"'))->toBeLessThan(strpos($html, 'data-test="guest-menu-button"'));

    $footer = substr($html, strpos($html, '<footer'));
    expect($footer)->not->toContain('$flux.appearance');
});

test('the user menu has the appearance switch and the social footer', function () {
    config()->set('portfolio.social', ['instagram' => 'https://instagram.com/example']);

    $this->actingAs(User::factory()->create())
        ->get(route('about'))
        ->assertOk()
        ->assertSee('data-test="sidebar-menu-button"', false)
        ->assertSee('data-test="appearance-switch"', false)
        ->assertDontSee('data-test="guest-menu-button"', false);
});

test('the header uses the short site name', function () {
    $html = $this->get(route('about'))->assertOk()->getContent();

    $brand = substr($html, strpos($html, '<header'), strpos($html, 'data-test="appearance-switch"') - strpos($html, '<header'));

    expect($brand)->toContain('paphoto')->not->toContain('Paul Armstrong Photography');
});

test('the menus and the page footer link to the galleries, about and contact', function () {
    $people = Gallery::factory()->create(['name' => 'People']);
    Gallery::factory()->client()->create(['name' => 'Private Family Shoot']);

    foreach ([null, User::factory()->create()] as $user) {
        $response = ($user ? $this->actingAs($user) : $this)->get(route('about'))->assertOk();

        $html = $response->getContent();
        $footerLinks = substr($html, strpos($html, '<footer'));

        expect($footerLinks)
            ->toContain(route('galleries.show', $people))
            ->toContain(route('about'))
            ->toContain(route('contact'))
            ->not->toContain('Private Family Shoot');

        expect(substr_count($html, 'aria-label="Site"'))->toBe(3);
    }
});

test('the social links come from the configuration', function () {
    expect(config('portfolio.social'))->toHaveKeys(['Facebook', 'Flickr', 'Instagram', '500px']);

    config()->set('portfolio.social', ['Instagram' => 'https://instagram.com/from-env']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('https://instagram.com/from-env', false)
        ->assertDontSee('https://www.facebook.com', false);
});

test('the public pages never mention exhibitions or fine art', function () {
    Gallery::factory()->create(['name' => 'People']);

    foreach (['home', 'about', 'contact'] as $route) {
        $this->get(route($route))
            ->assertOk()
            ->assertDontSeeText('exhibition', false)
            ->assertDontSeeText('fine art', false);
    }
});

test('the contact page renders a Turnstile widget when bot protection is configured', function () {
    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);

    $this->get(route('contact'))
        ->assertOk()
        ->assertSee('data-turnstile-sitekey="test-site-key"', false)
        ->assertSee('wire:ignore', false)
        ->assertDontSee('test-secret-key');
});

test('a visitor can send a message after Cloudflare verifies the challenge', function () {
    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true]),
    ]);
    Notification::fake();

    $admin = User::factory()->admin()->create();
    $member = User::factory()->create();

    Livewire::test('pages::contact')
        ->set('name', 'Alex Visitor')
        ->set('email', 'alex@example.com')
        ->set('message', 'I would love to know more about this shoot.')
        ->set('turnstileResponse', 'valid-turnstile-token')
        ->call('send')
        ->assertHasNoErrors()
        ->assertSet('sent', true)
        ->assertSet('message', '')
        ->assertSet('turnstileResponse', '')
        ->assertDispatched('turnstile-reset');

    Notification::assertSentTo($admin, ContactMessageReceived::class, fn (ContactMessageReceived $notification) => $notification->senderEmail === 'alex@example.com');
    Notification::assertNotSentTo($member, ContactMessageReceived::class);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
        && $request->isForm()
        && $request->data()['secret'] === 'test-secret-key'
        && $request->data()['response'] === 'valid-turnstile-token');
});

test('a contact message needs a name, a valid email address and a message', function () {
    Http::preventStrayRequests();
    Notification::fake();

    Livewire::test('pages::contact')
        ->set('name', '')
        ->set('email', 'not-an-email')
        ->set('message', 'short')
        ->call('send')
        ->assertHasErrors(['name', 'email', 'message', 'turnstileResponse'])
        ->assertSee('Please complete the bot challenge.')
        ->assertDispatched('turnstile-reset');

    Notification::assertNothingSent();
});

test('contact messages are rejected when Cloudflare does not verify the challenge', function () {
    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
            'success' => false,
            'error-codes' => ['invalid-input-response'],
        ]),
    ]);
    Notification::fake();

    Livewire::test('pages::contact')
        ->set('name', 'Alex Visitor')
        ->set('email', 'alex@example.com')
        ->set('message', 'I would love to know more about this shoot.')
        ->set('turnstileResponse', 'invalid-turnstile-token')
        ->call('send')
        ->assertHasErrors('turnstileResponse')
        ->assertSee('The bot challenge could not be verified. Please try again.')
        ->assertSet('sent', false)
        ->assertDispatched('turnstile-reset');

    Notification::assertNothingSent();
});

test('contact messages are rejected when Cloudflare cannot be reached', function () {
    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::failedConnection(),
    ]);
    Notification::fake();

    Livewire::test('pages::contact')
        ->set('name', 'Alex Visitor')
        ->set('email', 'alex@example.com')
        ->set('message', 'I would love to know more about this shoot.')
        ->set('turnstileResponse', 'valid-turnstile-token')
        ->call('send')
        ->assertHasErrors('turnstileResponse')
        ->assertSet('sent', false)
        ->assertDispatched('turnstile-reset');

    Notification::assertNothingSent();
});

test('contact messages are rejected and the widget is hidden when either Turnstile key is missing', function (string $missingKey) {
    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);
    config()->set($missingKey, null);
    Http::preventStrayRequests();
    Notification::fake();

    $this->get(route('contact'))
        ->assertOk()
        ->assertSee('Contact is temporarily unavailable because bot protection is not configured.')
        ->assertDontSee('data-turnstile-sitekey', false);

    Livewire::test('pages::contact')
        ->set('name', 'Alex Visitor')
        ->set('email', 'alex@example.com')
        ->set('message', 'I would love to know more about this shoot.')
        ->set('turnstileResponse', 'forged-turnstile-token')
        ->call('send')
        ->assertHasErrors('turnstileResponse')
        ->assertSet('sent', false)
        ->assertDispatched('turnstile-reset');

    Notification::assertNothingSent();
})->with([
    'missing site key' => 'services.turnstile.site_key',
    'missing secret key' => 'services.turnstile.secret_key',
]);

test('messages from bots that fill in the hidden field are discarded', function () {
    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true]),
    ]);
    Notification::fake();

    User::factory()->admin()->create();

    Livewire::test('pages::contact')
        ->set('name', 'Spam Bot')
        ->set('email', 'bot@example.com')
        ->set('message', 'Buy my cheap watches right now please.')
        ->set('website', 'https://spam.example.com')
        ->set('turnstileResponse', 'valid-turnstile-token')
        ->call('send')
        ->assertSet('sent', true)
        ->assertSet('turnstileResponse', '')
        ->assertDispatched('turnstile-reset');

    Notification::assertNothingSent();
});

test('contact messages are limited per visitor', function () {
    config([
        'services.turnstile.site_key' => 'test-site-key',
        'services.turnstile.secret_key' => 'test-secret-key',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'https://challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true]),
    ]);
    Notification::fake();

    User::factory()->admin()->create();

    $component = Livewire::test('pages::contact');

    foreach (range(1, 5) as $attempt) {
        $component
            ->set('name', 'Alex Visitor')
            ->set('email', 'alex@example.com')
            ->set('message', "Message number {$attempt} for the photographer.")
            ->set('turnstileResponse', "valid-turnstile-token-{$attempt}")
            ->call('send')
            ->assertHasNoErrors();
    }

    $component
        ->set('message', 'One message too many for this hour.')
        ->set('turnstileResponse', 'valid-turnstile-token-six')
        ->call('send')
        ->assertHasErrors('message');
});
