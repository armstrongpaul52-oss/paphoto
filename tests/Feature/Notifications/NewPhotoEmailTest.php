<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use App\Notifications\NewPhotosPublished;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;

beforeEach(function () {
    Notification::fake();

    $this->wildlife = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
    $this->travel = Gallery::factory()->create(['name' => 'Travel', 'code' => 'TRV']);
    $this->subscriber = User::factory()->create(['notify_new_photos' => true]);
});

function createOldPhoto(Gallery $gallery, int $minutesOld = 60): Photo
{
    return createPhoto(['created_at' => now()->subMinutes($minutesOld)], $gallery);
}

describe('announcing new images', function () {
    test('one email per subscriber covers a whole batch and names every gallery', function () {
        createOldPhoto($this->wildlife);
        createOldPhoto($this->wildlife);
        createOldPhoto($this->travel);

        $other = User::factory()->create(['notify_new_photos' => true]);

        $this->artisan('portfolio:announce-photos')->assertSuccessful();

        Notification::assertSentTo($this->subscriber, NewPhotosPublished::class, function (NewPhotosPublished $notification) {
            return $notification->total === 3
                && $notification->galleries[$this->wildlife->slug]['count'] === 2
                && $notification->galleries[$this->travel->slug]['count'] === 1;
        });
        Notification::assertSentTo($other, NewPhotosPublished::class);
        Notification::assertCount(2);
    });

    test('an image is only announced once', function () {
        createOldPhoto($this->wildlife);

        $this->artisan('portfolio:announce-photos')->assertSuccessful();
        $this->artisan('portfolio:announce-photos')->assertSuccessful();

        Notification::assertSentToTimes($this->subscriber, NewPhotosPublished::class, 1);
        expect(Photo::query()->whereNull('announced_at')->count())->toBe(0);
    });

    test('images that were only just uploaded wait for the rest of the batch', function () {
        createOldPhoto($this->wildlife, 5);

        $this->artisan('portfolio:announce-photos')->assertSuccessful();

        Notification::assertNothingSent();
        expect(Photo::query()->whereNull('announced_at')->count())->toBe(1);

        $this->artisan('portfolio:announce-photos --wait=0')->assertSuccessful();

        Notification::assertSentTo($this->subscriber, NewPhotosPublished::class);
    });

    test('images in password protected galleries are never announced', function () {
        $client = Gallery::factory()->create(['name' => 'Wedding', 'code' => 'WED', 'password' => 'secret-pass']);

        createOldPhoto($client);

        $this->artisan('portfolio:announce-photos')->assertSuccessful();

        Notification::assertNothingSent();
        expect(Photo::query()->whereNull('announced_at')->count())->toBe(0);
    });

    test('only verified users who asked for the emails receive them', function () {
        $unsubscribed = User::factory()->create(['notify_new_photos' => false]);
        $unverified = User::factory()->unverified()->create(['notify_new_photos' => true]);

        createOldPhoto($this->wildlife);

        $this->artisan('portfolio:announce-photos')->assertSuccessful();

        Notification::assertSentTo($this->subscriber, NewPhotosPublished::class);
        Notification::assertNotSentTo($unsubscribed, NewPhotosPublished::class);
        Notification::assertNotSentTo($unverified, NewPhotosPublished::class);
    });

    test('the email lists the galleries and has a working unsubscribe link', function () {
        $notification = new NewPhotosPublished(3, [
            'wildlife' => ['name' => 'Wildlife', 'url' => route('galleries.show', $this->wildlife), 'count' => 3],
        ]);

        $mail = $notification->toMail($this->subscriber);
        $html = (string) $mail->render();

        expect($mail->subject)->toContain('3 new images')
            ->and($html)->toContain('3 images in Wildlife')
            ->and($html)->toContain(route('galleries.show', $this->wildlife))
            ->and($html)->toContain('notifications/unsubscribe/'.$this->subscriber->id);
    });
});

describe('unsubscribing', function () {
    test('the link in the email switches the emails off', function () {
        $link = URL::signedRoute('notifications.unsubscribe', ['user' => $this->subscriber->id]);

        $this->get($link)
            ->assertOk()
            ->assertSee('You are unsubscribed');

        expect($this->subscriber->refresh()->notify_new_photos)->toBeFalse();
    });

    test('a link that was not signed by the site does nothing', function () {
        $this->get(route('notifications.unsubscribe', ['user' => $this->subscriber->id], absolute: false))
            ->assertForbidden();

        expect($this->subscriber->refresh()->notify_new_photos)->toBeTrue();
    });
});

describe('choosing the emails', function () {
    test('the sign up form offers the emails and they are off unless ticked', function () {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Email me when new images are added')
            ->assertSee(route('privacy'), false);

        $this->post(route('register.store'), [
            'name' => 'Ticked',
            'email' => 'ticked@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
            'notify_new_photos' => '1',
        ])->assertSessionHasNoErrors();

        auth()->logout();

        $this->post(route('register.store'), [
            'name' => 'Not ticked',
            'email' => 'unticked@example.com',
            'password' => 'Str0ng!Passw0rd',
            'password_confirmation' => 'Str0ng!Passw0rd',
        ])->assertSessionHasNoErrors();

        expect(User::query()->where('email', 'ticked@example.com')->value('notify_new_photos'))->toBeTrue()
            ->and(User::query()->where('email', 'unticked@example.com')->value('notify_new_photos'))->toBeFalse();
    });

    test('a member can switch the emails on and off in the profile settings', function () {
        $user = User::factory()->create(['notify_new_photos' => false]);

        Livewire::actingAs($user)
            ->test('pages::settings.profile')
            ->assertSet('notifyNewPhotos', false)
            ->set('notifyNewPhotos', true)
            ->call('updateProfileInformation')
            ->assertHasNoErrors();

        expect($user->refresh()->notify_new_photos)->toBeTrue();

        Livewire::actingAs($user)
            ->test('pages::settings.profile')
            ->assertSet('notifyNewPhotos', true)
            ->set('notifyNewPhotos', false)
            ->call('updateProfileInformation');

        expect($user->refresh()->notify_new_photos)->toBeFalse();
    });
});
