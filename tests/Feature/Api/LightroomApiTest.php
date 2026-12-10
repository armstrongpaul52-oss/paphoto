<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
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

    test('says when no token arrived and when the token is not recognised', function () {
        $this->getJson('/api/v1/ping')
            ->assertUnauthorized()
            ->assertJsonPath('reason', 'no_token_received');

        $this->withToken('1|notarealtoken')->getJson('/api/v1/ping')
            ->assertUnauthorized()
            ->assertJsonPath('reason', 'token_not_recognised');
    });

    test('accepts the token from the X-Paphoto-Token header when Authorization is missing', function () {
        $token = User::factory()->admin()->create()->createToken('Lightroom')->plainTextToken;

        $this->withHeader('X-Paphoto-Token', $token)->getJson('/api/v1/ping')->assertOk();
    });

    test('accepts the token from an access_token form field', function () {
        $token = User::factory()->admin()->create()->createToken('Lightroom')->plainTextToken;

        $this->postJson('/api/v1/photos', ['access_token' => $token])
            ->assertStatus(422);
    });

    test('is closed to users who are not admins', function () {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/ping')->assertForbidden();
        $this->getJson('/api/v1/photos')->assertForbidden();
    });

    test('is closed to blocked admins even when their token is valid', function () {
        $user = User::factory()->admin()->blocked()->create();
        $token = $user->createToken('Lightroom')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/ping')->assertForbidden();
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

describe('creating and editing galleries', function () {
    test('creates a public gallery', function () {
        asAdminWithToken();

        $this->postJson('/api/v1/galleries', ['name' => 'Street Life', 'code' => 'str', 'description' => 'City scenes'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Street Life')
            ->assertJsonPath('data.code', 'STR')
            ->assertJsonPath('data.slug', 'street-life')
            ->assertJsonPath('data.protected', false);

        $gallery = Gallery::query()->where('code', 'STR')->firstOrFail();

        expect($gallery->password)->toBeNull()
            ->and($gallery->description)->toBe('City scenes');
    });

    test('creates a client gallery with a hashed password that is never returned', function () {
        asAdminWithToken();

        $response = $this->postJson('/api/v1/galleries', ['name' => 'Smith Wedding', 'code' => 'SMW', 'password' => 'secret-pass'])
            ->assertCreated()
            ->assertJsonPath('data.protected', true);

        expect($response->getContent())->not->toContain('secret-pass')->not->toContain('password"');

        $gallery = Gallery::query()->where('code', 'SMW')->firstOrFail();

        expect($gallery->isProtected())->toBeTrue()
            ->and($gallery->password)->not->toBe('secret-pass')
            ->and(Hash::check('secret-pass', $gallery->password))->toBeTrue();
    });

    test('gives a gallery with a taken name its own slug', function () {
        asAdminWithToken();
        $this->wildlife->update(['slug' => 'wildlife']);

        $this->postJson('/api/v1/galleries', ['name' => 'Wildlife', 'code' => 'WL2'])
            ->assertCreated()
            ->assertJsonPath('data.slug', 'wildlife-2');
    });

    test('rejects a bad or taken code, a missing name and a short password', function () {
        asAdminWithToken();

        $this->postJson('/api/v1/galleries', ['name' => 'X', 'code' => 'A'])->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/galleries', ['name' => 'X', 'code' => 'TOOLONG1'])->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/galleries', ['name' => 'X', 'code' => 'WLD'])->assertJsonValidationErrors('code');
        $this->postJson('/api/v1/galleries', ['code' => 'NEW'])->assertJsonValidationErrors('name');
        $this->postJson('/api/v1/galleries', ['name' => 'X', 'code' => 'NEW', 'password' => 'abc'])->assertJsonValidationErrors('password');
    });

    test('sets and replaces a password', function () {
        asAdminWithToken();

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['password' => 'first-pass'])
            ->assertOk()
            ->assertJsonPath('data.protected', true);

        expect(Hash::check('first-pass', $this->wildlife->refresh()->password))->toBeTrue();

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['password' => 'second-pass'])->assertOk();

        expect(Hash::check('second-pass', $this->wildlife->refresh()->password))->toBeTrue();
    });

    test('removes an existing password and makes the gallery public', function () {
        asAdminWithToken();
        $this->wildlife->update(['password' => 'secret-pass']);

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['remove_password' => true])
            ->assertOk()
            ->assertJsonPath('data.protected', false);

        expect($this->wildlife->refresh()->password)->toBeNull()
            ->and(Gallery::query()->listed()->whereKey($this->wildlife->id)->exists())->toBeTrue();
    });

    test('removes a password through the method override Lightroom uses', function () {
        asAdminWithToken();
        $this->wildlife->update(['password' => 'secret-pass']);

        $this->postJson("/api/v1/galleries/{$this->wildlife->id}", ['remove_password' => true], ['X-HTTP-Method-Override' => 'PATCH'])
            ->assertOk()
            ->assertJsonPath('data.protected', false);
    });

    test('an empty password never removes the password', function () {
        asAdminWithToken();
        $this->wildlife->update(['password' => 'secret-pass']);

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['password' => ''])->assertOk();
        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['name' => 'Wild'])->assertOk();

        expect($this->wildlife->refresh()->isProtected())->toBeTrue();
    });

    test('rejects sending a password together with remove_password', function () {
        asAdminWithToken();
        $this->wildlife->update(['password' => 'secret-pass']);

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['password' => 'other-pass', 'remove_password' => true])
            ->assertJsonValidationErrors('password');

        expect(Hash::check('secret-pass', $this->wildlife->refresh()->password))->toBeTrue();
    });

    test('renames a gallery without touching its slug or code, and can clear the description', function () {
        asAdminWithToken();
        $this->wildlife->update(['description' => 'Birds']);

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['name' => 'Wild Life', 'description' => ''])
            ->assertOk()
            ->assertJsonPath('data.name', 'Wild Life');

        $this->wildlife->refresh();

        expect($this->wildlife->slug)->not->toBe('wild-life')
            ->and($this->wildlife->code)->toBe('WLD')
            ->and($this->wildlife->description)->toBeNull();
    });

    test('creates a gallery with downloads allowed and switches them on and off', function () {
        asAdminWithToken();

        $this->postJson('/api/v1/galleries', ['name' => 'Street', 'code' => 'STR'])
            ->assertCreated()
            ->assertJsonPath('data.allow_downloads', false);

        $this->postJson('/api/v1/galleries', ['name' => 'Client', 'code' => 'CLI', 'password' => 'secret-pass', 'allow_downloads' => true])
            ->assertCreated()
            ->assertJsonPath('data.allow_downloads', true)
            ->assertJsonPath('data.protected', true);

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['allow_downloads' => true])
            ->assertOk()
            ->assertJsonPath('data.allow_downloads', true);

        expect($this->wildlife->refresh()->allow_downloads)->toBeTrue();

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['name' => 'Wild'])->assertOk();

        expect($this->wildlife->refresh()->allow_downloads)->toBeTrue();

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['allow_downloads' => false])
            ->assertOk()
            ->assertJsonPath('data.allow_downloads', false);

        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['allow_downloads' => 'maybe'])
            ->assertJsonValidationErrors('allow_downloads');
    });

    test('gallery changes need an admin token', function () {
        $this->postJson('/api/v1/galleries', ['name' => 'X', 'code' => 'XX'])->assertUnauthorized();

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/galleries', ['name' => 'X', 'code' => 'XX'])->assertForbidden();
        $this->patchJson("/api/v1/galleries/{$this->wildlife->id}", ['remove_password' => true])->assertForbidden();
    });

    test('an unknown gallery is not found', function () {
        asAdminWithToken();

        $this->patchJson('/api/v1/galleries/99999', ['name' => 'X'])->assertNotFound();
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
