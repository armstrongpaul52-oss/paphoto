<?php

use App\Actions\Photos\RatePhoto;
use App\Models\Gallery;
use App\Models\Photo;
use App\Models\Rating;
use App\Models\User;
use App\Notifications\ContactMessageReceived;
use Livewire\Livewire;

beforeEach(function () {
    $this->admin = User::factory()->admin()->create();

    $this->actingAs($this->admin);

    $this->gallery = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
});

describe('the overview', function () {
    test('counts the images, views, ratings and favourites', function () {
        $first = Photo::factory()->for($this->gallery)->viewed(30)->create();
        $second = Photo::factory()->for($this->gallery)->viewed(12)->create();
        Photo::factory()->for($this->gallery)->create();

        Rating::factory()->for($first)->create(['stars' => 5]);
        Rating::factory()->for($first)->create(['stars' => 4]);
        Rating::factory()->for($second)->create(['stars' => 3]);

        User::factory()->create()->favoritePhotos()->attach($first);

        $totals = Livewire::test('pages::admin.dashboard')->instance()->totals;

        expect($totals)->toMatchArray([
            'photos' => 3,
            'views' => 42,
            'viewedPhotos' => 2,
            'ratings' => 3,
            'ratedPhotos' => 2,
            'averageRating' => 4.0,
            'favorites' => 1,
        ]);
    });

    test('shows empty states before anything has happened', function () {
        Livewire::test('pages::admin.dashboard')
            ->assertSee('No images have been viewed yet.')
            ->assertSee('No images have been rated yet.');
    });

    test('lists the ten most viewed images, the most viewed first', function () {
        foreach (range(1, 12) as $views) {
            Photo::factory()->for($this->gallery)->viewed($views)->create(['title' => sprintf('Views %02d', $views)]);
        }

        Photo::factory()->for($this->gallery)->create(['title' => 'Never opened']);

        $component = Livewire::test('pages::admin.dashboard');

        expect($component->instance()->mostViewed->pluck('title')->all())->toBe([
            'Views 12', 'Views 11', 'Views 10', 'Views 09', 'Views 08',
            'Views 07', 'Views 06', 'Views 05', 'Views 04', 'Views 03',
        ]);

        $component
            ->assertSee('Views 12')
            ->assertSee('Views 03')
            ->assertDontSee('Views 02')
            ->assertDontSee('Views 01')
            ->assertDontSee('Never opened');
    });

    test('lists the best rated images, with ties settled by the number of ratings', function () {
        $single = Photo::factory()->for($this->gallery)->create(['title' => 'Perfect single']);
        $trio = Photo::factory()->for($this->gallery)->create(['title' => 'Perfect trio']);
        $pair = Photo::factory()->for($this->gallery)->create(['title' => 'Strong pair']);
        $weak = Photo::factory()->for($this->gallery)->create(['title' => 'Weak one']);
        Photo::factory()->for($this->gallery)->create(['title' => 'Unrated']);

        Rating::factory()->for($single)->create(['stars' => 5]);
        Rating::factory()->count(3)->for($trio)->create(['stars' => 5]);
        Rating::factory()->for($pair)->create(['stars' => 5]);
        Rating::factory()->for($pair)->create(['stars' => 4]);
        Rating::factory()->for($weak)->create(['stars' => 2]);

        $component = Livewire::test('pages::admin.dashboard');

        expect($component->instance()->topRated->pluck('title')->all())
            ->toBe(['Perfect trio', 'Perfect single', 'Strong pair', 'Weak one']);

        $component->assertDontSee('Unrated');
    });

    test('shows the views of each gallery', function () {
        $travel = Gallery::factory()->create(['name' => 'Travel', 'code' => 'TRV', 'sort_order' => 1]);

        Photo::factory()->for($this->gallery)->viewed(5)->create();
        Photo::factory()->for($this->gallery)->viewed(7)->create();
        Photo::factory()->for($travel)->viewed(3)->create();

        $galleries = Livewire::test('pages::admin.dashboard')->instance()->galleries;

        expect($galleries->pluck('photos_sum_views_count', 'code')->map(fn (mixed $views): int => (int) $views)->all())
            ->toBe(['WLD' => 12, 'TRV' => 3]);
    });
});

describe('the notifications', function () {
    test('show who rated which image', function () {
        $photo = createPhoto(['title' => 'Heron at dawn'], $this->gallery);

        app(RatePhoto::class)->handle(User::factory()->create(['name' => 'Alex Visitor']), $photo, 5);

        Livewire::test('pages::admin.notifications')
            ->assertSee('Alex Visitor rated')
            ->assertSee('Heron at dawn')
            ->assertSee('WLD-0001')
            ->assertSee('View image');
    });

    test('explain that nothing has happened yet', function () {
        Livewire::test('pages::admin.notifications')
            ->assertSee('Nothing to show yet');
    });

    test('can be marked as read one by one', function () {
        app(RatePhoto::class)->handle(User::factory()->create(), createPhoto([], $this->gallery), 4);

        $notification = $this->admin->unreadNotifications()->sole();

        Livewire::test('pages::admin.notifications')->call('markAsRead', $notification->id);

        expect($this->admin->unreadNotifications()->count())->toBe(0)
            ->and($this->admin->notifications()->count())->toBe(1);
    });

    test('can all be marked as read at once', function () {
        $photo = createPhoto([], $this->gallery);

        foreach (range(3, 5) as $stars) {
            app(RatePhoto::class)->handle(User::factory()->create(), $photo, $stars);
        }

        expect($this->admin->unreadNotifications()->count())->toBe(3);

        Livewire::test('pages::admin.notifications')->call('markAllAsRead');

        expect($this->admin->unreadNotifications()->count())->toBe(0);
    });

    test('of another administrator cannot be marked as read', function () {
        $otherAdmin = User::factory()->admin()->create();

        app(RatePhoto::class)->handle(User::factory()->create(), createPhoto([], $this->gallery), 3);

        $theirs = $otherAdmin->unreadNotifications()->sole();

        Livewire::test('pages::admin.notifications')->call('markAsRead', $theirs->id);

        expect($otherAdmin->unreadNotifications()->count())->toBe(1);
    });

    test('include messages from the contact form with a reply link', function () {
        $this->admin->notify(new ContactMessageReceived('Sam Sender', 'sam@example.com', 'Where was the heron photographed?'));

        Livewire::test('pages::admin.notifications')
            ->assertSee('New message from Sam Sender')
            ->assertSee('Where was the heron photographed?')
            ->assertSee('mailto:sam@example.com', false);
    });

    test('are only for administrators', function () {
        $this->actingAs(User::factory()->create())
            ->get(route('admin.notifications.index'))
            ->assertForbidden();
    });
});
