<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->gallery = Gallery::factory()->client('correct-horse')->create(['name' => 'Smith Wedding']);

    $this->photo = createPhoto(['title' => 'First dance'], $this->gallery);
});

test('a client gallery asks for the password and hides its images', function () {
    $this->get(route('galleries.show', $this->gallery))
        ->assertOk()
        ->assertSee('This gallery is private')
        ->assertDontSee('First dance');
});

test('a wrong password keeps the gallery locked', function () {
    Livewire::test('pages::galleries.show', ['gallery' => $this->gallery])
        ->set('password', 'wrong-password')
        ->call('unlock')
        ->assertHasErrors('password')
        ->assertSee('This gallery is private')
        ->assertDontSee('First dance');
});

test('the right password unlocks the gallery for the rest of the session', function () {
    Livewire::test('pages::galleries.show', ['gallery' => $this->gallery])
        ->set('password', 'correct-horse')
        ->call('unlock')
        ->assertHasNoErrors()
        ->assertSee('First dance')
        ->assertDontSee('This gallery is private');

    $this->get(route('galleries.show', $this->gallery))
        ->assertSee('First dance')
        ->assertDontSee('This gallery is private');
});

test('changing the password locks the gallery again for everyone', function () {
    Livewire::test('pages::galleries.show', ['gallery' => $this->gallery])
        ->set('password', 'correct-horse')
        ->call('unlock');

    $this->gallery->update(['password' => 'a-brand-new-password']);

    $this->get(route('galleries.show', $this->gallery))
        ->assertSee('This gallery is private')
        ->assertDontSee('First dance');
});

test('unlocking one client gallery does not unlock another', function () {
    $other = Gallery::factory()->client('other-password')->create();
    createPhoto(['title' => 'Other family'], $other);

    Livewire::test('pages::galleries.show', ['gallery' => $this->gallery])
        ->set('password', 'correct-horse')
        ->call('unlock');

    $this->get(route('galleries.show', $other))
        ->assertSee('This gallery is private')
        ->assertDontSee('Other family');
});

test('administrators can open a client gallery without the password', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get(route('galleries.show', $this->gallery))
        ->assertSee('First dance')
        ->assertDontSee('This gallery is private');
});

test('a regular member still needs the password', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('galleries.show', $this->gallery))
        ->assertSee('This gallery is private')
        ->assertDontSee('First dance');
});

test('password guesses are limited', function () {
    $component = Livewire::test('pages::galleries.show', ['gallery' => $this->gallery]);

    foreach (range(1, 5) as $attempt) {
        $component->set('password', "guess-{$attempt}")->call('unlock')->assertHasErrors('password');
    }

    $component
        ->set('password', 'correct-horse')
        ->call('unlock')
        ->assertHasErrors('password')
        ->assertSee('Too many attempts')
        ->assertDontSee('First dance');
});

test('the images of a locked gallery cannot be loaded through the grid', function () {
    Livewire::test('photo-grid', ['gallery' => $this->gallery])->assertForbidden();
});

test('a locked gallery cannot be rated, favourited or counted through the grid', function () {
    $member = User::factory()->create();
    $open = Gallery::factory()->create();

    // The grid of an open gallery must not give access to photos of a locked one.
    Livewire::actingAs($member)->test('photo-grid', ['gallery' => $open])->call('rate', $this->photo->id, 5)->assertNotFound();
    Livewire::actingAs($member)->test('photo-grid', ['gallery' => $open])->call('toggleFavorite', $this->photo->id)->assertNotFound();
    Livewire::actingAs($member)->test('photo-grid', ['gallery' => $open])->call('trackView', $this->photo->id)->assertNotFound();

    expect($this->photo->refresh()->views_count)->toBe(0)
        ->and(Photo::query()->whereHas('ratings')->count())->toBe(0);
});

test('open galleries are never password protected', function () {
    $open = Gallery::factory()->create();

    expect($open->isProtected())->toBeFalse()
        ->and($this->gallery->isProtected())->toBeTrue();
});
