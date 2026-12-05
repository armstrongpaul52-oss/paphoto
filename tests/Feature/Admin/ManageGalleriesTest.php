<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());
});

test('the galleries are listed with their code and whether they are public', function () {
    Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
    Gallery::factory()->client()->create(['name' => 'Smith Wedding', 'code' => 'SMW']);

    Livewire::test('pages::admin.galleries.index')
        ->assertSee('Wildlife')
        ->assertSee('WLD')
        ->assertSee('Public')
        ->assertSee('Smith Wedding')
        ->assertSee('SMW')
        ->assertSee('Client gallery');
});

test('a public gallery can be created', function () {
    Livewire::test('pages::admin.galleries.index')
        ->call('create')
        ->set('name', 'Street Life')
        ->set('code', 'str')
        ->set('description', 'Scenes from the city.')
        ->call('save')
        ->assertHasNoErrors();

    $gallery = Gallery::query()->where('code', 'STR')->sole();

    expect($gallery->name)->toBe('Street Life')
        ->and($gallery->slug)->toBe('street-life')
        ->and($gallery->description)->toBe('Scenes from the city.')
        ->and($gallery->isProtected())->toBeFalse();
});

test('a gallery with a password becomes a client gallery', function () {
    Livewire::test('pages::admin.galleries.index')
        ->set('name', 'Smith Wedding')
        ->set('code', 'SMW')
        ->set('password', 'bride-and-groom')
        ->call('save')
        ->assertHasNoErrors();

    $gallery = Gallery::query()->where('code', 'SMW')->sole();

    expect($gallery->isProtected())->toBeTrue()
        ->and($gallery->password)->not->toBe('bride-and-groom')
        ->and(Hash::check('bride-and-groom', $gallery->password))->toBeTrue();
});

test('the code must be two to six capital letters or digits and unique', function (string $code) {
    Gallery::factory()->create(['code' => 'WLD']);

    Livewire::test('pages::admin.galleries.index')
        ->set('name', 'Another gallery')
        ->set('code', $code)
        ->call('save')
        ->assertHasErrors('code');

    expect(Gallery::query()->count())->toBe(1);
})->with([
    'too short' => 'A',
    'too long' => 'ABCDEFG',
    'symbols' => 'A-B',
    'already taken' => 'wld',
]);

test('a password needs at least six characters', function () {
    Livewire::test('pages::admin.galleries.index')
        ->set('name', 'Smith Wedding')
        ->set('code', 'SMW')
        ->set('password', 'abc')
        ->call('save')
        ->assertHasErrors('password');

    expect(Gallery::query()->count())->toBe(0);
});

test('two galleries with the same name get different addresses', function () {
    $component = Livewire::test('pages::admin.galleries.index');

    $component->set('name', 'People')->set('code', 'PEO')->call('save')->assertHasNoErrors();
    $component->set('name', 'People')->set('code', 'PPL')->call('save')->assertHasNoErrors();

    expect(Gallery::query()->orderBy('id')->pluck('slug')->all())->toBe(['people', 'people-2']);
});

test('a gallery can be renamed but its code and address stay the same', function () {
    $gallery = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
    $slug = $gallery->slug;

    Livewire::test('pages::admin.galleries.index')
        ->call('edit', $gallery->id)
        ->assertSet('name', 'Wildlife')
        ->assertSet('code', 'WLD')
        ->set('name', 'Wild Animals')
        ->set('description', 'Birds and beasts.')
        ->set('code', 'HACK')
        ->call('save')
        ->assertHasNoErrors();

    $gallery->refresh();

    expect($gallery->name)->toBe('Wild Animals')
        ->and($gallery->description)->toBe('Birds and beasts.')
        ->and($gallery->code)->toBe('WLD')
        ->and($gallery->slug)->toBe($slug);
});

test('the password is kept when the field is left empty and replaced when a new one is entered', function () {
    $gallery = Gallery::factory()->client('first-password')->create();

    $component = Livewire::test('pages::admin.galleries.index')->call('edit', $gallery->id);

    $component->call('save')->assertHasNoErrors();

    expect(Hash::check('first-password', $gallery->refresh()->password))->toBeTrue();

    $component->call('edit', $gallery->id)->set('password', 'second-password')->call('save')->assertHasNoErrors();

    expect(Hash::check('second-password', $gallery->refresh()->password))->toBeTrue();
});

test('the edit form says whether a password is set', function () {
    $client = Gallery::factory()->client()->create();
    $public = Gallery::factory()->create();

    Livewire::test('pages::admin.galleries.index')
        ->call('edit', $client->id)
        ->assertSet('hasPassword', true)
        ->assertSee('A password is set.')
        ->call('edit', $public->id)
        ->assertSet('hasPassword', false)
        ->assertSee('No password is set.');
});

test('the password can be removed to make a client gallery public', function () {
    $gallery = Gallery::factory()->client()->create();

    Livewire::test('pages::admin.galleries.index')
        ->call('edit', $gallery->id)
        ->set('removePassword', true)
        ->call('save')
        ->assertHasNoErrors();

    expect($gallery->refresh()->isProtected())->toBeFalse();
});

test('downloads are off for a new gallery and can be switched on when creating it', function () {
    Livewire::test('pages::admin.galleries.index')
        ->set('name', 'Street Life')
        ->set('code', 'STR')
        ->call('save')
        ->assertHasNoErrors();

    expect(Gallery::query()->where('code', 'STR')->sole()->allow_downloads)->toBeFalse();

    Livewire::test('pages::admin.galleries.index')
        ->set('name', 'Smith Wedding')
        ->set('code', 'SMW')
        ->set('password', 'bride-and-groom')
        ->set('allowDownloads', true)
        ->call('save')
        ->assertHasNoErrors();

    $client = Gallery::query()->where('code', 'SMW')->sole();

    expect($client->isProtected())->toBeTrue()
        ->and($client->allow_downloads)->toBeTrue();
});

test('downloads can be switched on and off for an existing gallery', function () {
    $gallery = Gallery::factory()->client()->create();

    Livewire::test('pages::admin.galleries.index')
        ->call('edit', $gallery->id)
        ->assertSet('allowDownloads', false)
        ->set('allowDownloads', true)
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Downloads');

    expect($gallery->refresh()->allow_downloads)->toBeTrue()
        ->and($gallery->isProtected())->toBeTrue();

    Livewire::test('pages::admin.galleries.index')
        ->call('edit', $gallery->id)
        ->assertSet('allowDownloads', true)
        ->set('allowDownloads', false)
        ->call('save');

    expect($gallery->refresh()->allow_downloads)->toBeFalse();
});

test('an empty gallery can be deleted', function () {
    $gallery = Gallery::factory()->create();

    Livewire::test('pages::admin.galleries.index')
        ->call('confirmDelete', $gallery->id)
        ->call('delete');

    expect(Gallery::query()->whereKey($gallery->id)->exists())->toBeFalse();
});

test('a gallery that still holds images cannot be deleted', function () {
    $gallery = Gallery::factory()->create();
    Photo::factory()->for($gallery)->create();

    Livewire::test('pages::admin.galleries.index')
        ->call('confirmDelete', $gallery->id)
        ->call('delete');

    expect(Gallery::query()->whereKey($gallery->id)->exists())->toBeTrue()
        ->and(Photo::query()->count())->toBe(1);
});

test('members cannot create, edit or delete galleries', function () {
    $gallery = Gallery::factory()->create();
    $member = User::factory()->create();

    Livewire::actingAs($member)
        ->test('pages::admin.galleries.index')
        ->set('name', 'Sneaky')
        ->set('code', 'SNK')
        ->call('save')
        ->assertForbidden();

    Livewire::actingAs($member)
        ->test('pages::admin.galleries.index')
        ->call('confirmDelete', $gallery->id)
        ->assertForbidden();

    expect(Gallery::query()->count())->toBe(1);
});
