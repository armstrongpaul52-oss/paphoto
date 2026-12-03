<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\Rating;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->wildlife = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
    $this->travel = Gallery::factory()->create(['name' => 'Travel', 'code' => 'TRV']);
});

describe('the image list', function () {
    test('shows each image with its sku, gallery and statistics', function () {
        $photo = createPhoto(['title' => 'Heron at dawn', 'views_count' => 42], $this->wildlife);

        Rating::factory()->for($photo)->create(['stars' => 4]);
        Rating::factory()->for($photo)->create(['stars' => 5]);

        Livewire::test('pages::admin.photos.index')
            ->assertSee('Heron at dawn')
            ->assertSee('WLD-0001')
            ->assertSee('Wildlife')
            ->assertSee('42')
            ->assertSee('4.5')
            ->assertSee('(2)');
    });

    test('explains how to get started when there are no images', function () {
        Livewire::test('pages::admin.photos.index')
            ->assertSee('No images yet');
    });

    test('can be searched by title or sku', function () {
        createPhoto(['title' => 'Heron at dawn'], $this->wildlife);
        createPhoto(['title' => 'Old harbour'], $this->travel);

        Livewire::test('pages::admin.photos.index')
            ->set('search', 'heron')
            ->assertSee('Heron at dawn')
            ->assertDontSee('Old harbour')
            ->set('search', 'TRV-0001')
            ->assertSee('Old harbour')
            ->assertDontSee('Heron at dawn')
            ->set('search', 'nothing like this')
            ->assertSee('No images match your search');
    });

    test('can be limited to one gallery', function () {
        createPhoto(['title' => 'Heron at dawn'], $this->wildlife);
        createPhoto(['title' => 'Old harbour'], $this->travel);

        Livewire::test('pages::admin.photos.index')
            ->set('galleryId', (string) $this->travel->id)
            ->assertSee('Old harbour')
            ->assertDontSee('Heron at dawn');
    });

    test('can be sorted by the number of views', function () {
        createPhoto(['title' => 'Popular one', 'views_count' => 99], $this->wildlife);
        createPhoto(['title' => 'Quiet one', 'views_count' => 1], $this->wildlife);

        Livewire::test('pages::admin.photos.index')
            ->assertSeeInOrder(['Quiet one', 'Popular one'])
            ->set('sort', 'views')
            ->assertSeeInOrder(['Popular one', 'Quiet one']);
    });

    test('deletes an image together with its files and ratings', function () {
        $photo = createPhoto(['title' => 'Heron at dawn'], $this->wildlife);
        Rating::factory()->for($photo)->create();

        $directory = 'photos/'.$photo->getFirstMedia(Photo::COLLECTION)->uuid;

        Storage::disk('s3')->assertExists("{$directory}/photo.jpg");

        Livewire::test('pages::admin.photos.index')
            ->call('confirmDelete', $photo->id)
            ->call('delete')
            ->assertDontSee('Heron at dawn');

        expect(Photo::query()->count())->toBe(0)
            ->and(Rating::query()->count())->toBe(0);

        Storage::disk('s3')->assertMissing("{$directory}/photo.jpg");
        Storage::disk('s3')->assertMissing("{$directory}/conversions/photo-thumb.webp");
    });

    test('deletes the selected images in one go', function () {
        $heron = createPhoto(['title' => 'Heron at dawn'], $this->wildlife);
        $harbour = createPhoto(['title' => 'Old harbour'], $this->wildlife);
        $musician = createPhoto(['title' => 'Street musician'], $this->wildlife);

        Livewire::test('pages::admin.photos.index')
            ->set('selected', [(string) $heron->id, (string) $musician->id])
            ->call('confirmDeleteSelected')
            ->call('deleteSelected')
            ->assertSet('selected', [])
            ->assertSee('Old harbour')
            ->assertDontSee('Heron at dawn')
            ->assertDontSee('Street musician');

        expect(Photo::query()->pluck('id')->all())->toBe([$harbour->id]);
    });

    test('selects every image on the page at once', function () {
        $first = createPhoto([], $this->wildlife);
        $second = createPhoto([], $this->wildlife);

        Livewire::test('pages::admin.photos.index')
            ->set('selectPage', true)
            ->assertSet('selected', [(string) $second->id, (string) $first->id])
            ->set('selectPage', false)
            ->assertSet('selected', []);
    });

    test('cannot be used by members', function () {
        $photo = createPhoto([], $this->wildlife);
        $member = User::factory()->create();

        Livewire::actingAs($member)
            ->test('pages::admin.photos.index')
            ->call('confirmDelete', $photo->id)
            ->assertForbidden();

        Livewire::actingAs($member)
            ->test('pages::admin.photos.index')
            ->set('selected', [(string) $photo->id])
            ->call('deleteSelected')
            ->assertForbidden();

        expect(Photo::query()->count())->toBe(1);
    });
});

describe('the edit screen', function () {
    test('shows the details and camera information of the image', function () {
        $photo = createPhoto([
            'title' => 'Heron at dawn',
            'description' => 'A grey heron waiting in the reeds.',
            'taken_at' => Carbon::parse('2024-03-12 08:30:00'),
        ], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->assertSet('title', 'Heron at dawn')
            ->assertSet('description', 'A grey heron waiting in the reeds.')
            ->assertSet('takenAt', '2024-03-12T08:30')
            ->assertSee('WLD-0001')
            ->assertSee('Canon EOS R5')
            ->assertSee('f/2.8');
    });

    test('saves a new title, description and date', function () {
        $photo = createPhoto([], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->set('title', 'Heron at dawn')
            ->set('description', 'A grey heron waiting in the reeds.')
            ->set('takenAt', '2023-11-05T17:45')
            ->call('save')
            ->assertHasNoErrors();

        $photo->refresh();

        expect($photo->title)->toBe('Heron at dawn')
            ->and($photo->description)->toBe('A grey heron waiting in the reeds.')
            ->and($photo->taken_at->format('Y-m-d H:i'))->toBe('2023-11-05 17:45');
    });

    test('clears the description and date when the fields are emptied', function () {
        $photo = createPhoto(['description' => 'Something', 'taken_at' => Carbon::parse('2020-01-02 03:04:05')], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->set('description', '')
            ->set('takenAt', '')
            ->call('save')
            ->assertHasNoErrors();

        $photo->refresh();

        expect($photo->description)->toBeNull()
            ->and($photo->taken_at)->toBeNull();
    });

    test('needs a title and a valid date', function () {
        $photo = createPhoto(['title' => 'Heron at dawn'], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->set('title', '')
            ->set('takenAt', 'not a date')
            ->call('save')
            ->assertHasErrors(['title', 'takenAt']);

        expect($photo->refresh()->title)->toBe('Heron at dawn');
    });

    test('reads the date and camera settings from the stored image again', function () {
        $photo = Photo::factory()->for($this->wildlife)->withoutExif()->create();

        $photo->addMedia(UploadedFile::fake()->createWithContent('shot.jpg', jpegWithExif()))
            ->toMediaCollection(Photo::COLLECTION);

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo->refresh()])
            ->call('refreshExif')
            ->assertSet('takenAt', '2024-03-12T08:30');

        $photo->refresh();

        expect($photo->taken_at->format('Y-m-d H:i:s'))->toBe('2024-03-12 08:30:00')
            ->and($photo->exif['camera'])->toBe('Canon EOS R5');
    });

    test('keeps what is stored when the image has no exif data', function () {
        $photo = createPhoto(['taken_at' => Carbon::parse('2020-01-02 03:04:05')], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->call('refreshExif')
            ->assertSet('takenAt', '2020-01-02T03:04');

        expect($photo->refresh()->taken_at->format('Y-m-d H:i:s'))->toBe('2020-01-02 03:04:05');
    });

    test('deletes the image and goes back to the list', function () {
        $photo = createPhoto([], $this->wildlife);

        $directory = 'photos/'.$photo->getFirstMedia(Photo::COLLECTION)->uuid;

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->call('delete')
            ->assertRedirect(route('admin.photos.index'));

        expect(Photo::query()->count())->toBe(0);

        Storage::disk('s3')->assertMissing("{$directory}/photo.jpg");
    });

    test('saves the image and moves on to the next one in the list', function () {
        $oldest = createPhoto(['title' => 'First'], $this->wildlife);
        $middle = createPhoto(['title' => 'Second'], $this->wildlife);
        $newest = createPhoto(['title' => 'Third'], $this->wildlife);

        // The list shows the newest image first, so the image after the newest is the middle one.
        Livewire::test('pages::admin.photos.edit', ['photo' => $newest])
            ->assertSee('1 of 3')
            ->assertSeeHtml('data-test="save-and-next-button"')
            ->set('title', 'Heron at dawn')
            ->set('description', 'Waiting in the reeds.')
            ->call('saveAndNext')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.photos.edit', $middle));

        expect($newest->refresh()->title)->toBe('Heron at dawn')
            ->and($newest->description)->toBe('Waiting in the reeds.');

        Livewire::test('pages::admin.photos.edit', ['photo' => $middle])
            ->assertSee('2 of 3')
            ->assertSeeHtml(route('admin.photos.edit', $newest))
            ->assertSeeHtml(route('admin.photos.edit', $oldest));
    });

    test('does not move on when the image has errors', function () {
        $first = createPhoto(['title' => 'First'], $this->wildlife);
        createPhoto(['title' => 'Second'], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $first])
            ->set('title', '')
            ->call('saveAndNext')
            ->assertHasErrors(['title'])
            ->assertNoRedirect();
    });

    test('stays on the last image of the list and offers no next image', function () {
        // The list shows the newest image first, so the oldest image is the last one.
        $oldest = createPhoto(['title' => 'Oldest'], $this->wildlife);
        $newest = createPhoto(['title' => 'Newest'], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $oldest])
            ->assertSee('2 of 2')
            ->assertSeeHtml('data-test="next-photo-button"')
            ->assertDontSeeHtml('data-test="save-and-next-button"')
            ->set('title', 'Changed')
            ->call('saveAndNext')
            ->assertNoRedirect();

        expect($oldest->refresh()->title)->toBe('Changed')
            ->and($newest->refresh()->title)->toBe('Newest');
    });

    test('follows the order of a list sorted by title, even after the title is changed', function () {
        $apple = createPhoto(['title' => 'Apple'], $this->wildlife);
        $banana = createPhoto(['title' => 'Banana'], $this->wildlife);
        $cherry = createPhoto(['title' => 'Cherry'], $this->wildlife);

        Livewire::withQueryParams(['sort' => 'title'])
            ->test('pages::admin.photos.edit', ['photo' => $apple])
            ->assertSet('sort', 'title')
            ->assertSee('1 of 3')
            ->set('title', 'Zebra')
            ->call('saveAndNext')
            ->assertRedirect(route('admin.photos.edit', ['photo' => $banana, 'sort' => 'title']));

        Livewire::withQueryParams(['sort' => 'title'])
            ->test('pages::admin.photos.edit', ['photo' => $cherry])
            ->assertSee('2 of 3');
    });

    test('only steps through the images of the gallery the list was filtered on', function () {
        $first = createPhoto(['title' => 'Heron'], $this->wildlife);
        createPhoto(['title' => 'Paris'], $this->travel);
        $second = createPhoto(['title' => 'Owl'], $this->wildlife);

        Livewire::withQueryParams(['galleryId' => (string) $this->wildlife->id])
            ->test('pages::admin.photos.edit', ['photo' => $second])
            ->assertSee('1 of 2')
            ->set('title', 'Barn owl')
            ->call('saveAndNext')
            ->assertRedirect(route('admin.photos.edit', ['photo' => $first, 'galleryId' => $this->wildlife->id]));
    });

    test('hides the pager when the image is not part of the filtered list', function () {
        $photo = createPhoto(['title' => 'Heron'], $this->wildlife);

        Livewire::withQueryParams(['search' => 'nothing like this'])
            ->test('pages::admin.photos.edit', ['photo' => $photo])
            ->assertDontSeeHtml('data-test="photo-pager"')
            ->assertDontSeeHtml('data-test="save-and-next-button"');
    });

    test('moves the image to another gallery from the edit screen', function () {
        $photo = createPhoto(['title' => 'Heron'], $this->wildlife);
        $sku = $photo->sku;

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->assertSet('photoGallery', (string) $this->wildlife->id)
            ->assertSeeHtml('data-test="gallery-select"')
            ->set('photoGallery', (string) $this->travel->id)
            ->call('save')
            ->assertHasNoErrors();

        expect($photo->refresh()->gallery_id)->toBe($this->travel->id)
            ->and($photo->sku)->toBe($sku);
    });

    test('moves the image to another gallery when saving and moving on', function () {
        $first = createPhoto(['title' => 'First'], $this->wildlife);
        $second = createPhoto(['title' => 'Second'], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $second])
            ->set('photoGallery', (string) $this->travel->id)
            ->call('saveAndNext')
            ->assertRedirect(route('admin.photos.edit', $first));

        expect($second->refresh()->gallery_id)->toBe($this->travel->id);
    });

    test('rejects a gallery that does not exist', function () {
        $photo = createPhoto(['title' => 'Heron'], $this->wildlife);

        Livewire::test('pages::admin.photos.edit', ['photo' => $photo])
            ->set('photoGallery', '99999')
            ->call('save')
            ->assertHasErrors(['photoGallery']);

        expect($photo->refresh()->gallery_id)->toBe($this->wildlife->id);
    });

    test('moves the ticked images to another gallery from the list', function () {
        $one = createPhoto(['title' => 'One'], $this->wildlife);
        $two = createPhoto(['title' => 'Two'], $this->wildlife);
        $three = createPhoto(['title' => 'Three'], $this->wildlife);

        Livewire::test('pages::admin.photos.index')
            ->set('selected', [(string) $one->id, (string) $two->id])
            ->assertSeeHtml('data-test="move-selected-button"')
            ->set('moveToGalleryId', (string) $this->travel->id)
            ->call('moveSelected')
            ->assertHasNoErrors()
            ->assertSet('selected', []);

        expect($one->refresh()->gallery_id)->toBe($this->travel->id)
            ->and($two->refresh()->gallery_id)->toBe($this->travel->id)
            ->and($three->refresh()->gallery_id)->toBe($this->wildlife->id);
    });

    test('needs a gallery to move the ticked images to', function () {
        $photo = createPhoto(['title' => 'One'], $this->wildlife);

        Livewire::test('pages::admin.photos.index')
            ->set('selected', [(string) $photo->id])
            ->call('moveSelected')
            ->assertHasErrors(['moveToGalleryId']);

        expect($photo->refresh()->gallery_id)->toBe($this->wildlife->id);
    });

    test('is linked from the image list with the filters of the list', function () {
        $photo = createPhoto(['title' => 'Heron'], $this->wildlife);

        Livewire::test('pages::admin.photos.index')
            ->set('sort', 'title')
            ->assertSeeHtml(route('admin.photos.edit', ['photo' => $photo, 'sort' => 'title']));
    });

    test('cannot be used by members', function () {
        $photo = createPhoto(['title' => 'Heron at dawn'], $this->wildlife);
        $member = User::factory()->create();

        Livewire::actingAs($member)
            ->test('pages::admin.photos.edit', ['photo' => $photo])
            ->set('title', 'Changed')
            ->call('save')
            ->assertForbidden();

        Livewire::actingAs($member)
            ->test('pages::admin.photos.edit', ['photo' => $photo])
            ->call('delete')
            ->assertForbidden();

        expect($photo->refresh()->title)->toBe('Heron at dawn')
            ->and(Photo::query()->count())->toBe(1);
    });
});

test('steps through a list sorted by rating', function () {
    $this->actingAs(User::factory()->admin()->create());
    $gallery = Gallery::factory()->create();

    $low = createPhoto(['title' => 'Low'], $gallery);
    $high = createPhoto(['title' => 'High'], $gallery);

    Rating::factory()->for($low)->create(['stars' => 2]);
    Rating::factory()->for($high)->create(['stars' => 5]);

    Livewire::withQueryParams(['sort' => 'rating'])
        ->test('pages::admin.photos.edit', ['photo' => $high])
        ->assertSee('1 of 2')
        ->call('saveAndNext')
        ->assertRedirect(route('admin.photos.edit', ['photo' => $low, 'sort' => 'rating']));
});
