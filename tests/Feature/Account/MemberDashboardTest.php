<?php

use App\Models\Gallery;
use App\Models\Rating;
use App\Models\User;
use Livewire\Livewire;

test('a member sees how many images they saved and rated, and their latest ratings', function () {
    $member = User::factory()->create(['name' => 'Alex Visitor']);
    $gallery = Gallery::factory()->create();

    $heron = createPhoto(['title' => 'Heron at dawn'], $gallery);
    $harbour = createPhoto(['title' => 'Old harbour'], $gallery);

    $member->favoritePhotos()->attach([$heron->id, $harbour->id]);
    Rating::factory()->for($heron)->for($member)->create(['stars' => 4]);

    $component = Livewire::actingAs($member)->test('pages::dashboard');

    expect($component->instance()->favoritesCount)->toBe(2)
        ->and($component->instance()->ratingsCount)->toBe(1);

    $component
        ->assertSee('Welcome, Alex Visitor')
        ->assertSee('Your recent ratings')
        ->assertSee('Heron at dawn')
        ->assertDontSee('Old harbour');
});

test('the ratings and favourites of other members are not shown', function () {
    $member = User::factory()->create();
    $other = User::factory()->create();
    $photo = createPhoto(['title' => 'Heron at dawn']);

    $other->favoritePhotos()->attach($photo);
    Rating::factory()->for($photo)->for($other)->create();

    $component = Livewire::actingAs($member)->test('pages::dashboard');

    expect($component->instance()->favoritesCount)->toBe(0)
        ->and($component->instance()->ratingsCount)->toBe(0);

    $component->assertDontSee('Your recent ratings');
});
