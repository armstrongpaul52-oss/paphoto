<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function () {
    $this->wildlife = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
    $this->travel = Gallery::factory()->create(['name' => 'Travel', 'code' => 'TRV']);
});

function asAdminWithToken(): User
{
    $user = User::factory()->admin()->create();

    Sanctum::actingAs($user);

    return $user;
}

describe('access', function () {
    test('needs a token', function () {
        $this->getJson('/api/v1/ping')->assertUnauthorized();
        $this->getJson('/api/v1/galleries')->assertUnauthorized();
        $this->postJson('/api/v1/photos')->assertUnauthorized();
    });

    test('is closed to users who are not admins', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/ping')->assertForbidden();
        $this->getJson('/api/v1/photos')->assertForbidden();
    });

    test('accepts a real bearer token of an admin', function () {
        $token = User::factory()->admin()->create()->createToken('Lightroom')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/ping')
            ->assertOk()
            ->assertJsonPath('max_size_kb', 51200);
    });
});

describe('galleries', function () {
    test('lists the galleries with their photo counts', function () {
        asAdminWithToken();
        createPhoto(gallery: $this->wildlife);

        $this->getJson('/api/v1/galleries')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonFragment(['id' => $this->wildlife->id, 'name' => 'Wildlife', 'code' => 'WLD', 'photos_count' => 1]);
    });
});

describe('listing photos', function () {
    test('lists photos newest first and filters by gallery', function () {
        asAdminWithToken();
        $first = createPhoto(['title' => 'First'], $this->wildlife);
        $second = createPhoto(['title' => 'Second'], $this->wildlife);
        createPhoto(['title' => 'Elsewhere'], $this->travel);

        $this->getJson('/api/v1/photos?gallery_id='.$this->wildlife->id)
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $second->id)
            ->assertJsonPath('data.1.id', $first->id)
            ->assertJsonPath('data.0.gallery.name', 'Wildlife');
    });

    test('fetches particular photos by id', function () {
        asAdminWithToken();
        $one = createPhoto(gallery: $this->wildlife);
        createPhoto(gallery: $this->wildlife);
        $three = createPhoto(gallery: $this->travel);

        $this->getJson("/api/v1/photos?ids={$one->id},{$three->id},9999")
            ->assertOk()
            ->assertJsonCount(2, 'data');
    });

    test('shows a single photo', function () {
        asAdminWithToken();
        $photo = createPhoto(['title' => 'Heron'], $this->wildlife);

        $this->getJson("/api/v1/photos/{$photo->id}")
            ->assertOk()
            ->assertJsonPath('data.title', 'Heron')
            ->assertJsonPath('data.sku', $photo->sku);
    });
});

describe('uploading', function () {
    test('adds an image to the gallery with its title and description', function () {
        asAdminWithToken();

        $response = $this->postJson('/api/v1/photos', [
            'gallery_id' => $this->wildlife->id,
            'title' => 'Heron at dawn',
            'description' => 'Low mist over the lake.',
            'file' => UploadedFile::fake()->createWithContent('IMG_0001.jpg', jpegWithExif()),
        ])
            ->assertCreated()
            ->assertJsonPath('data.title', 'Heron at dawn')
            ->assertJsonPath('data.sku', 'WLD-0001')
            ->assertJsonPath('data.gallery_id', $this->wildlife->id);

        $photo = Photo::query()->findOrFail($response->json('data.id'));

        expect($photo->description)->toBe('Low mist over the lake.')
            ->and($photo->taken_at->format('Y-m-d H:i:s'))->toBe('2024-03-12 08:30:00')
            ->and($photo->width)->toBe(120)
            ->and($photo->getFirstMedia(Photo::COLLECTION))->not->toBeNull();
    });

    test('takes the title from the file name when none is sent', function () {
        asAdminWithToken();

        $this->postJson('/api/v1/photos', [
            'gallery_id' => $this->wildlife->id,
            'file' => UploadedFile::fake()->createWithContent('red-kite.jpg', jpegWithExif()),
        ])->assertCreated()->assertJsonPath('data.title', 'red kite');
    });

    test('rejects a missing gallery, a missing file and files that are not images', function () {
        asAdminWithToken();

        $this->postJson('/api/v1/photos', ['gallery_id' => 99999, 'file' => UploadedFile::fake()->image('a.jpg')])
            ->assertUnprocessable()->assertJsonValidationErrors(['gallery_id']);

        $this->postJson('/api/v1/photos', ['gallery_id' => $this->wildlife->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);

        $this->postJson('/api/v1/photos', ['gallery_id' => $this->wildlife->id, 'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors(['file']);

        expect(Photo::query()->count())->toBe(0);
    });
});

describe('editing', function () {
    test('changes the title, description, gallery and date taken', function () {
        asAdminWithToken();
        $photo = createPhoto(['title' => 'Old'], $this->wildlife);
        $sku = $photo->sku;

        $this->patchJson("/api/v1/photos/{$photo->id}", [
            'title' => 'New title',
            'description' => 'New description',
            'gallery_id' => $this->travel->id,
            'taken_at' => '2024-05-01 10:00:00',
        ])->assertOk()->assertJsonPath('data.title', 'New title');

        $photo->refresh();

        expect($photo->title)->toBe('New title')
            ->and($photo->description)->toBe('New description')
            ->and($photo->gallery_id)->toBe($this->travel->id)
            ->and($photo->sku)->toBe($sku)
            ->and($photo->taken_at->format('Y-m-d H:i'))->toBe('2024-05-01 10:00');
    });

    test('only touches what is sent and can clear the description', function () {
        asAdminWithToken();
        $photo = createPhoto(['title' => 'Keep', 'description' => 'Remove me'], $this->wildlife);

        $this->patchJson("/api/v1/photos/{$photo->id}", ['description' => ''])->assertOk();

        $photo->refresh();

        expect($photo->title)->toBe('Keep')
            ->and($photo->description)->toBeNull()
            ->and($photo->gallery_id)->toBe($this->wildlife->id);
    });

    test('rejects an empty title and an unknown gallery', function () {
        asAdminWithToken();
        $photo = createPhoto(['title' => 'Keep'], $this->wildlife);

        $this->patchJson("/api/v1/photos/{$photo->id}", ['title' => '', 'gallery_id' => 99999])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['title', 'gallery_id']);

        expect($photo->refresh()->title)->toBe('Keep');
    });
});

describe('method override', function () {
    // Lightroom can only send GET and POST, so the plug-in sends PATCH and DELETE as POST.
    test('accepts an edit sent as POST with the override header', function () {
        asAdminWithToken();
        $photo = createPhoto(['title' => 'Old'], $this->wildlife);

        $this->postJson("/api/v1/photos/{$photo->id}", ['title' => 'New'], ['X-HTTP-Method-Override' => 'PATCH'])
            ->assertOk()
            ->assertJsonPath('data.title', 'New');

        expect($photo->refresh()->title)->toBe('New');
    });

    test('accepts a delete sent as POST with the override header', function () {
        asAdminWithToken();
        $photo = createPhoto(gallery: $this->wildlife);

        $this->post("/api/v1/photos/{$photo->id}", [], ['Accept' => 'application/json', 'X-HTTP-Method-Override' => 'DELETE'])
            ->assertNoContent();

        expect(Photo::query()->find($photo->id))->toBeNull();
    });
});

describe('replacing the file', function () {
    test('swaps the image and keeps the details', function () {
        asAdminWithToken();
        $photo = createPhoto(['title' => 'Heron', 'description' => 'Keep me'], $this->wildlife);
        $sku = $photo->sku;
        $oldUuid = $photo->getFirstMedia(Photo::COLLECTION)->uuid;

        $this->postJson("/api/v1/photos/{$photo->id}/file", [
            'file' => UploadedFile::fake()->createWithContent('heron-v2.jpg', jpegWithExif(['width' => 200, 'height' => 100])),
        ])->assertOk()->assertJsonPath('data.width', 200);

        $photo->refresh();
        $media = $photo->getFirstMedia(Photo::COLLECTION);

        expect($photo->sku)->toBe($sku)
            ->and($photo->title)->toBe('Heron')
            ->and($photo->description)->toBe('Keep me')
            ->and($photo->width)->toBe(200)
            ->and($photo->height)->toBe(100)
            ->and($photo->exif['camera'])->toBe('Canon EOS R5')
            ->and($media->file_name)->toBe('heron-v2.jpg')
            ->and($media->uuid)->not->toBe($oldUuid)
            ->and($photo->getMedia(Photo::COLLECTION))->toHaveCount(1);
    });

    test('rejects a file that is not an image', function () {
        asAdminWithToken();
        $photo = createPhoto(gallery: $this->wildlife);

        $this->postJson("/api/v1/photos/{$photo->id}/file", [
            'file' => UploadedFile::fake()->create('a.pdf', 10, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors(['file']);
    });
});

describe('deleting', function () {
    test('removes the photo and its image', function () {
        asAdminWithToken();
        $photo = createPhoto(gallery: $this->wildlife);
        $keep = createPhoto(gallery: $this->wildlife);
        $media = $photo->getFirstMedia(Photo::COLLECTION);

        $this->deleteJson("/api/v1/photos/{$photo->id}")->assertNoContent();

        expect(Photo::query()->find($photo->id))->toBeNull()
            ->and(Photo::query()->find($keep->id))->not->toBeNull();

        Storage::disk('s3')->assertMissing("photos/{$media->uuid}/{$media->file_name}");
    });

    test('answers 404 for a photo that is already gone', function () {
        asAdminWithToken();

        $this->deleteJson('/api/v1/photos/99999')->assertNotFound();
    });
});
