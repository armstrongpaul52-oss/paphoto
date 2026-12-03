<?php

use App\Models\Gallery;
use App\Models\Photo;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->gallery = Gallery::factory()->create(['name' => 'Wildlife', 'code' => 'WLD']);
});

test('the upload screen offers the drop zone and the galleries', function () {
    $this->get(route('admin.photos.upload'))
        ->assertOk()
        ->assertSee('_filepond/scripts', false)
        ->assertSee('Wildlife (WLD)')
        ->assertSee('Add to gallery');
});

test('the drop zone sends the original file so its exif data is kept', function () {
    $html = $this->get(route('admin.photos.upload'))->assertOk()->getContent();

    expect($html)->toContain('\\u0022allowImageTransform\\u0022:false')
        ->and($html)->toContain('\\u0022allowImageResize\\u0022:false')
        ->and($html)->toContain('\\u0022allowImageCrop\\u0022:false');
});

test('the drop zone scripts load from the address the site is opened on', function () {
    $this->get(route('admin.photos.upload'))
        ->assertOk()
        ->assertSee('src="/_filepond/scripts?v=', false)
        ->assertSee('href="/_filepond/styles?v=', false)
        ->assertDontSee('localhost:8000/_filepond', false);
});

test('the upload screen asks for a gallery first when none exists', function () {
    Gallery::query()->delete();

    $this->get(route('admin.photos.upload'))
        ->assertOk()
        ->assertSee('Create a gallery first');
});

test('an image is added to the gallery with the date taken read from its exif data', function () {
    $file = UploadedFile::fake()->createWithContent('heron-at-dawn.jpg', jpegWithExif());

    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [$file])
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('processing', false)
        ->assertSet('failed', [])
        ->assertSet('files', []);

    $photo = Photo::query()->sole();
    $media = $photo->getFirstMedia(Photo::COLLECTION);

    expect($photo->gallery_id)->toBe($this->gallery->id)
        ->and($photo->sku)->toBe('WLD-0001')
        ->and($photo->title)->toBe('heron at dawn')
        ->and($photo->taken_at->format('Y-m-d H:i:s'))->toBe('2024-03-12 08:30:00')
        ->and($photo->exif)->toMatchArray([
            'camera' => 'Canon EOS R5',
            'lens' => 'RF100-500mm F4.5-7.1 L IS USM',
            'focal_length' => 400.0,
            'aperture' => 7.1,
            'exposure_time' => 0.004,
            'iso' => 800,
        ])
        ->and($photo->width)->toBe(120)
        ->and($photo->height)->toBe(80)
        ->and($media->disk)->toBe('s3')
        ->and($media->file_name)->toBe('heron-at-dawn.jpg');

    Storage::disk('s3')->assertExists("photos/{$media->uuid}/heron-at-dawn.jpg");
    Storage::disk('s3')->assertExists("photos/{$media->uuid}/conversions/heron-at-dawn-thumb.webp");
    Storage::disk('s3')->assertExists("photos/{$media->uuid}/conversions/heron-at-dawn-large.webp");
});

test('the resized copies keep the colour profile of the original so the colours are not dulled', function () {
    $tag = fn (string $type, string $body): string => $type."\0\0\0\0".$body;
    $fixed = fn (float ...$values): string => implode('', array_map(fn (float $value): string => pack('N', (int) round($value * 65536)), $values));
    $text = fn (string $value): string => $tag('text', $value."\0");

    $description = 'Test RGB';
    $tags = [
        'desc' => $tag('desc', pack('N', strlen($description) + 1).$description."\0".str_repeat("\0", 78)),
        'cprt' => $text('none'),
        'wtpt' => $tag('XYZ ', $fixed(0.9642, 1.0, 0.8249)),
        'rXYZ' => $tag('XYZ ', $fixed(0.4361, 0.2225, 0.0139)),
        'gXYZ' => $tag('XYZ ', $fixed(0.3851, 0.7169, 0.0971)),
        'bXYZ' => $tag('XYZ ', $fixed(0.1431, 0.0606, 0.7141)),
        'rTRC' => $tag('curv', pack('N', 1).pack('n', 0x0233)),
    ];

    $table = '';
    $data = '';
    $offset = 128 + 4 + (count($tags) + 2) * 12;
    foreach ($tags as $signature => $content) {
        $content = str_pad($content, (int) (ceil(strlen($content) / 4) * 4), "\0");
        $table .= $signature.pack('NN', $offset + strlen($data), strlen($content));
        $data .= $content;
    }
    $curveOffset = $offset + strlen($data) - strlen($content);
    $table .= 'gTRC'.pack('NN', $curveOffset, strlen($content)).'bTRC'.pack('NN', $curveOffset, strlen($content));

    $body = pack('N', count($tags) + 2).$table.$data;
    $header = pack('N', 128 + strlen($body))."\0\0\0\0".pack('N', 0x02200000).'mntr'.'RGB '.'XYZ '
        .pack('n6', 2024, 1, 1, 0, 0, 0).'acsp'.str_repeat("\0", 24).pack('N', 0).$fixed(0.9642, 1.0, 0.8249)
        .str_repeat("\0", 48);
    $profile = $header.$body;

    $image = new Imagick;
    $image->newImage(600, 400, new ImagickPixel('rgb(200,40,40)'), 'jpg');
    $image->setImageProfile('icc', $profile);
    $original = $image->getImageBlob();

    expect((new Imagick)->readImageBlob($original))->toBeTrue();

    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->createWithContent('tagged.jpg', $original)])
        ->call('save')
        ->assertHasNoErrors();

    $media = Photo::query()->sole()->getFirstMedia(Photo::COLLECTION);

    foreach (['thumb', 'large'] as $conversion) {
        $converted = new Imagick;
        $converted->readImageBlob(Storage::disk('s3')->get("photos/{$media->uuid}/conversions/tagged-{$conversion}.webp"));

        expect($converted->getImageProfiles('icc', false))->toBe(['icc']);
    }
});

test('an image without exif data is added without a date', function () {
    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->image('plain.jpg', 600, 400)])
        ->call('save')
        ->assertHasNoErrors();

    $photo = Photo::query()->sole();

    expect($photo->taken_at)->toBeNull()
        ->and($photo->exif)->toBeNull()
        ->and($photo->width)->toBe(600)
        ->and($photo->height)->toBe(400);
});

test('the stored size of a sideways photo is the size it is shown at', function () {
    $file = UploadedFile::fake()->createWithContent('portrait.jpg', jpegWithExif(['orientation' => 6, 'width' => 120, 'height' => 80]));

    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [$file])
        ->call('save');

    $photo = Photo::query()->sole();

    expect($photo->width)->toBe(80)
        ->and($photo->height)->toBe(120);
});

test('many images are added one request at a time and each one gets the next sku', function () {
    $files = collect(range(1, 5))
        ->map(fn (int $number) => UploadedFile::fake()->image("shot-{$number}.jpg", 600, 400))
        ->all();

    $component = Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', $files)
        ->call('save')
        ->assertSet('processing', true)
        ->assertSet('total', 5)
        ->assertCount('files', 4);

    expect(Photo::query()->count())->toBe(1);

    foreach (range(1, 4) as $step) {
        $component->call('save');
    }

    $component
        ->assertSet('processing', false)
        ->assertSet('failed', [])
        ->assertSet('files', []);

    expect(Photo::query()->orderBy('id')->pluck('sku')->all())
        ->toBe(['WLD-0001', 'WLD-0002', 'WLD-0003', 'WLD-0004', 'WLD-0005'])
        ->and(Photo::query()->orderBy('id')->pluck('title')->all())
        ->toBe(['shot 1', 'shot 2', 'shot 3', 'shot 4', 'shot 5']);
});

test('the title and description of the new images can be filled in afterwards', function () {
    $component = Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->image('img-0001.jpg')])
        ->call('save');

    $photo = Photo::query()->sole();

    $component
        ->assertSet("details.{$photo->id}.title", 'img 0001')
        ->set("details.{$photo->id}.title", 'Heron at dawn')
        ->set("details.{$photo->id}.description", 'A grey heron waiting in the reeds.')
        ->call('saveDetails')
        ->assertHasNoErrors();

    expect($photo->refresh()->title)->toBe('Heron at dawn')
        ->and($photo->description)->toBe('A grey heron waiting in the reeds.');
});

test('every new image needs a title', function () {
    $component = Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->image('img-0001.jpg')])
        ->call('save');

    $photo = Photo::query()->sole();

    $component
        ->set("details.{$photo->id}.title", '')
        ->call('saveDetails')
        ->assertHasErrors("details.{$photo->id}.title");

    expect($photo->refresh()->title)->toBe('img 0001');
});

test('only the images added in this session can be changed from the review list', function () {
    $other = createPhoto(['title' => 'Untouched']);

    $component = Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->image('mine.jpg')])
        ->call('save');

    $component
        ->set("details.{$other->id}", ['title' => 'Hacked', 'description' => 'Hacked'])
        ->call('saveDetails');

    expect($other->refresh()->title)->toBe('Untouched');
});

test('a file that is not an image is not added', function () {
    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')])
        ->call('save')
        ->assertSet('failed', ['notes.pdf']);

    expect(Photo::query()->count())->toBe(0);
});

test('an unsuitable file is refused as soon as it arrives', function () {
    $component = Livewire::test('pages::admin.photos.upload')
        ->set('files', [UploadedFile::fake()->create('notes.pdf', 100, 'application/pdf')]);

    $stored = $component->get('files')[0]->getFilename();

    $component
        ->call('validateUploadedFile', $stored)
        ->assertReturned(false)
        ->assertHasErrors('files')
        ->assertSet('files', []);
});

test('a suitable file is accepted as soon as it arrives', function () {
    $component = Livewire::test('pages::admin.photos.upload')
        ->set('files', [UploadedFile::fake()->image('heron.jpg')]);

    $stored = $component->get('files')[0]->getFilename();

    $component
        ->call('validateUploadedFile', $stored)
        ->assertReturned(true)
        ->assertHasNoErrors()
        ->assertCount('files', 1);
});

test('a gallery has to be chosen', function () {
    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', '')
        ->set('files', [UploadedFile::fake()->image('heron.jpg')])
        ->call('save')
        ->assertHasErrors('galleryId');

    expect(Photo::query()->count())->toBe(0);
});

test('at least one image has to be added', function () {
    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->call('save')
        ->assertHasErrors('files');
});

test('a save call that arrives after the images were added changes nothing', function () {
    $component = Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->image('heron.jpg')])
        ->call('save')
        ->assertSet('processing', false);

    $component->call('save')->assertHasNoErrors();

    expect(Photo::query()->count())->toBe(1);
});

test('images that no longer fit in a gallery without free skus are reported as failed', function () {
    $this->gallery->forceFill(['sku_sequence' => Gallery::MAX_SKU_SEQUENCE - 1])->save();

    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [
            UploadedFile::fake()->image('a.jpg'),
            UploadedFile::fake()->image('b.jpg'),
            UploadedFile::fake()->image('c.jpg'),
        ])
        ->call('save')
        ->call('save')
        ->assertSet('processing', false)
        ->assertSet('failed', ['b.jpg', 'c.jpg'])
        ->assertHasErrors('files');

    expect(Photo::query()->pluck('sku')->all())->toBe(['WLD-9999']);
});

test('an image that cannot be stored leaves no half created record behind', function () {
    config(['media-library.max_file_size' => 10]);

    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->image('big.jpg', 600, 400)])
        ->call('save')
        ->assertSet('failed', ['big.jpg']);

    expect(Photo::query()->count())->toBe(0);
});

test('members cannot add images', function () {
    Livewire::actingAs(User::factory()->create())
        ->test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', [UploadedFile::fake()->image('heron.jpg')])
        ->call('save')
        ->assertForbidden();

    expect(Photo::query()->count())->toBe(0);
});

test('after a batch of images the review list shows a title and description for every image', function () {
    $files = collect(range(1, 12))
        ->map(fn (int $number) => UploadedFile::fake()->createWithContent("image-{$number}.jpg", jpegWithExif()))
        ->all();

    $component = Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', $files);

    foreach (range(1, 12) as $attempt) {
        $component->call('save');
    }

    $component
        ->assertSet('processing', false)
        ->assertSet('failed', [])
        ->assertNotDispatched('filepond-reset-files')
        ->assertSeeHtml('wire:key="upload-review"')
        ->assertDontSeeHtml('wire:key="upload-dropzone"')
        ->assertSee('Save details');

    expect(substr_count($component->html(), 'data-test="created-photo"'))->toBe(12)
        ->and($component->html())->toContain('details.1.title')
        ->and($component->html())->toContain('details.12.description');

    $component->set('details.1.title', 'Changed')->call('saveDetails')->assertHasNoErrors();
});

test('while images are being added the page retries a request the server answered with an error', function () {
    $files = collect(range(1, 3))
        ->map(fn (int $number) => UploadedFile::fake()->createWithContent("image-{$number}.jpg", jpegWithExif()))
        ->all();

    Livewire::test('pages::admin.photos.upload')
        ->set('galleryId', (string) $this->gallery->id)
        ->set('files', $files)
        ->call('save')
        ->assertSet('processing', true)
        ->assertSeeHtml('data-test="progress"')
        ->assertSeeHtml("\$interceptAction('save'")
        ->assertSeeHtml('data-test="upload-stalled"');
});
