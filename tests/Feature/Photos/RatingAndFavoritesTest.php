<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\Rating;
use App\Models\User;
use App\Models\VisitorFavorite;
use App\Notifications\PhotoRated;
use App\Support\Visitor;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->gallery = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
    $this->photo = createPhoto(['title' => 'Heron at dawn'], $this->gallery);
    $this->member = User::factory()->create(['name' => 'Alex Visitor']);
});

describe('ratings', function () {
    test('a member can rate an image from one to five stars', function () {
        Notification::fake();

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->call('rate', $this->photo->id, 4)
            ->assertReturned(['rating' => 4, 'favorite' => false, 'average' => 4.0, 'count' => 1]);

        expect(Rating::query()->whereBelongsTo($this->photo)->whereBelongsTo($this->member)->value('stars'))->toBe(4);
    });

    test('rating the same image again changes the rating instead of adding another', function () {
        Notification::fake();

        $grid = Livewire::actingAs($this->member)->test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('rate', $this->photo->id, 2)->call('rate', $this->photo->id, 5);

        expect(Rating::query()->count())->toBe(1)
            ->and(Rating::query()->first()->stars)->toBe(5);
    });

    test('choosing the same star twice removes the rating', function () {
        Notification::fake();

        $grid = Livewire::actingAs($this->member)->test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('rate', $this->photo->id, 3)
            ->call('rate', $this->photo->id, 3)
            ->assertReturned(['rating' => 0, 'favorite' => false, 'average' => null, 'count' => 0]);

        expect(Rating::query()->count())->toBe(0);
    });

    test('the average combines the ratings of all members', function () {
        Notification::fake();

        Rating::factory()->for($this->photo)->create(['stars' => 5]);
        Rating::factory()->for($this->photo)->create(['stars' => 2]);

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->call('rate', $this->photo->id, 2)
            ->assertReturned(['rating' => 2, 'favorite' => false, 'average' => 3.0, 'count' => 3]);
    });

    test('only whole stars from one to five are accepted', function (int $stars) {
        Notification::fake();

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->call('rate', $this->photo->id, $stars)
            ->assertHasErrors('stars');

        expect(Rating::query()->count())->toBe(0);
    })->with([0, 6, -1]);

    test('the administrators are notified when an image is rated', function () {
        Notification::fake();

        $admin = User::factory()->admin()->create();
        $otherMember = User::factory()->create();

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->call('rate', $this->photo->id, 5);

        Notification::assertSentTo($admin, PhotoRated::class, function (PhotoRated $notification) {
            return $notification->photoId === $this->photo->id
                && $notification->sku === $this->photo->sku
                && $notification->stars === 5
                && $notification->raterName === 'Alex Visitor';
        });
        Notification::assertNotSentTo($otherMember, PhotoRated::class);
        Notification::assertNotSentTo($this->member, PhotoRated::class);
    });

    test('the rating notification is stored for the admin area and sent by email', function () {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->call('rate', $this->photo->id, 5);

        $notification = $admin->notifications()->first();

        expect($notification)->not->toBeNull()
            ->and($notification->data['sku'])->toBe($this->photo->sku)
            ->and($notification->data['stars'])->toBe(5)
            ->and($notification->data['user'])->toBe('Alex Visitor')
            ->and($notification->data['message'])->toContain('Heron at dawn');
    });

    test('removing a rating does not notify anyone', function () {
        $admin = User::factory()->admin()->create();
        Rating::factory()->for($this->photo)->for($this->member)->create(['stars' => 3]);

        Notification::fake();

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->call('rate', $this->photo->id, 3);

        Notification::assertNothingSent();
        expect($admin->notifications()->count())->toBe(0);
    });

    test('a guest can rate an image without logging in', function () {
        Notification::fake();

        Livewire::test('photo-grid', ['gallery' => $this->gallery])
            ->call('rate', $this->photo->id, 4)
            ->assertNoRedirect()
            ->assertReturned(['rating' => 4, 'favorite' => false, 'average' => 4.0, 'count' => 1]);

        $rating = Rating::query()->sole();

        expect($rating->user_id)->toBeNull()
            ->and($rating->visitor_token)->not->toBeNull()
            ->and($rating->stars)->toBe(4);
    });

    test('a guest rating the same image again changes it, and the same star removes it', function () {
        Notification::fake();

        $grid = Livewire::test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('rate', $this->photo->id, 2)->call('rate', $this->photo->id, 5);

        expect(Rating::query()->count())->toBe(1)->and(Rating::query()->sole()->stars)->toBe(5);

        $grid->call('rate', $this->photo->id, 5);

        expect(Rating::query()->count())->toBe(0);
    });

    test('the administrators are notified about a guest rating', function () {
        Notification::fake();

        $admin = User::factory()->admin()->create();

        Livewire::test('photo-grid', ['gallery' => $this->gallery])->call('rate', $this->photo->id, 5);

        Notification::assertSentTo($admin, PhotoRated::class, fn (PhotoRated $notification) => $notification->raterName === 'A visitor');
    });

    test('a guest rating can be stored with the notification text', function () {
        $admin = User::factory()->admin()->create();

        Livewire::test('photo-grid', ['gallery' => $this->gallery])->call('rate', $this->photo->id, 3);

        expect($admin->notifications()->first()->data['user'])->toBe('A visitor');
    });

    test('ratings and favourites given as a guest move to the account when the guest logs in', function () {
        Notification::fake();

        $other = createPhoto([], $this->gallery);
        $grid = Livewire::test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('rate', $this->photo->id, 4)
            ->call('rate', $other->id, 2)
            ->call('toggleFavorite', $this->photo->id);

        Rating::factory()->for($other)->for($this->member)->create(['stars' => 5]);

        event(new Login('web', $this->member, false));

        expect(Rating::query()->whereBelongsTo($this->member)->pluck('stars', 'photo_id')->all())
            ->toBe([$this->photo->id => 4, $other->id => 5])
            ->and(Rating::query()->whereNull('user_id')->count())->toBe(0)
            ->and($this->member->favoritePhotos()->pluck('photos.id')->all())->toBe([$this->photo->id])
            ->and(VisitorFavorite::query()->count())->toBe(0);
    });

    test('the grid highlights the stars the member gave', function () {
        Rating::factory()->for($this->photo)->for($this->member)->create(['stars' => 4]);

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->assertSeeHtml('data-rating="4"')
            ->assertSee('4.0 · 1 rating');
    });

    test('rating is limited so that a script cannot flood the notifications', function () {
        Notification::fake();

        $grid = Livewire::actingAs($this->member)->test('photo-grid', ['gallery' => $this->gallery]);

        foreach (range(1, 90) as $attempt) {
            $grid->call('rate', $this->photo->id, $attempt % 2 === 0 ? 2 : 3);
        }

        Notification::fake();

        $grid->call('rate', $this->photo->id, 5);

        Notification::assertNothingSent();
    });
});

describe('favourites', function () {
    test('a member can save an image to the favourites and remove it again', function () {
        $grid = Livewire::actingAs($this->member)->test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('toggleFavorite', $this->photo->id)
            ->assertReturned(['rating' => 0, 'favorite' => true, 'average' => null, 'count' => 0]);

        expect($this->member->favoritePhotos()->pluck('photos.id')->all())->toBe([$this->photo->id]);

        $grid->call('toggleFavorite', $this->photo->id)
            ->assertReturned(['rating' => 0, 'favorite' => false, 'average' => null, 'count' => 0]);

        expect($this->member->favoritePhotos()->count())->toBe(0);
    });

    test('a guest can save an image to the favourites and remove it again', function () {
        $grid = Livewire::test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('toggleFavorite', $this->photo->id)
            ->assertNoRedirect()
            ->assertReturned(['rating' => 0, 'favorite' => true, 'average' => null, 'count' => 0]);

        expect(VisitorFavorite::query()->count())->toBe(1);

        $grid->call('toggleFavorite', $this->photo->id)
            ->assertReturned(['rating' => 0, 'favorite' => false, 'average' => null, 'count' => 0]);

        expect(VisitorFavorite::query()->count())->toBe(0);
    });

    test('a guest sees only their own favourites on the favourites page', function () {
        $other = createPhoto(['title' => 'Not a favourite'], $this->gallery);
        VisitorFavorite::query()->create(['visitor_token' => (string) Str::uuid(), 'photo_id' => $other->id]);

        $token = (string) Str::uuid();
        VisitorFavorite::query()->create(['visitor_token' => $token, 'photo_id' => $this->photo->id]);

        $this->withCookie(Visitor::COOKIE, $token)
            ->get(route('favorites'))
            ->assertOk()
            ->assertSee('Heron at dawn')
            ->assertDontSee('Not a favourite');
    });

    test('the favourites page lists only the images the member saved', function () {
        $other = createPhoto(['title' => 'Not a favourite'], $this->gallery);
        $this->member->favoritePhotos()->attach($this->photo);

        $this->actingAs($this->member)
            ->get(route('favorites'))
            ->assertOk()
            ->assertSee('Heron at dawn')
            ->assertDontSee($other->title);
    });

    test('the favourites of other members are private', function () {
        User::factory()->create()->favoritePhotos()->attach($this->photo);

        $this->actingAs($this->member)
            ->get(route('favorites'))
            ->assertOk()
            ->assertSee('No favourites yet')
            ->assertDontSee('Heron at dawn');
    });

    test('a guest without favourites sees an empty favourites page', function () {
        $this->get(route('favorites'))
            ->assertOk()
            ->assertSee('No favourites yet');
    });

    test('a favourite in a client gallery stays hidden until the gallery is unlocked', function () {
        $client = Gallery::factory()->client('secret-word')->create();
        $private = createPhoto(['title' => 'Private portrait'], $client);
        $this->member->favoritePhotos()->attach($private);

        $this->actingAs($this->member)
            ->get(route('favorites'))
            ->assertDontSee('Private portrait');

        Livewire::actingAs($this->member)
            ->test('pages::galleries.show', ['gallery' => $client])
            ->set('password', 'secret-word')
            ->call('unlock');

        $this->get(route('favorites'))->assertSee('Private portrait');
    });

    test('an image the member favourited can be removed from the favourites page', function () {
        $this->member->favoritePhotos()->attach($this->photo);

        Livewire::actingAs($this->member)
            ->test('photo-grid', ['favoritesOnly' => true])
            ->assertSee('Heron at dawn')
            ->call('toggleFavorite', $this->photo->id)
            ->assertDontSee('Heron at dawn')
            ->assertSee('No favourites yet');
    });

});

describe('views', function () {
    test('opening an image counts a view once per session', function () {
        $grid = Livewire::test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('trackView', $this->photo->id)
            ->call('trackView', $this->photo->id);

        expect($this->photo->refresh()->views_count)->toBe(1);
    });

    test('each image has its own count', function () {
        $second = createPhoto([], $this->gallery);

        $grid = Livewire::test('photo-grid', ['gallery' => $this->gallery]);

        $grid->call('trackView', $this->photo->id)->call('trackView', $second->id);

        expect($this->photo->refresh()->views_count)->toBe(1)
            ->and($second->refresh()->views_count)->toBe(1);
    });

    test('the views of administrators are not counted', function () {
        Livewire::actingAs(User::factory()->admin()->create())
            ->test('photo-grid', ['gallery' => $this->gallery])
            ->call('trackView', $this->photo->id);

        expect($this->photo->refresh()->views_count)->toBe(0);
    });

    test('an image that is not in the gallery cannot be counted through its grid', function () {
        $elsewhere = createPhoto();

        Livewire::test('photo-grid', ['gallery' => $this->gallery])
            ->call('trackView', $elsewhere->id)
            ->assertNotFound();

        expect(Photo::query()->sum('views_count'))->toBe(0);
    });
});
