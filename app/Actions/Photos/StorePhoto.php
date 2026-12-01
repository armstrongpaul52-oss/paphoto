<?php

namespace App\Actions\Photos;

use App\Concerns\PhotoValidationRules;
use App\Models\Gallery;
use App\Models\Photo;
use App\Support\ExifReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use RuntimeException;
use Throwable;

class StorePhoto
{
    use PhotoValidationRules;

    public function __construct(private ExifReader $exifReader) {}

    /**
     * Add an uploaded image to a gallery.
     *
     * The capture date and camera settings are read from the image's EXIF data,
     * the next SKU of the gallery is issued, and the image is stored (with its
     * thumbnail and large versions) on the media library disk.
     *
     * @throws ValidationException When the file is not a suitable image, or the gallery has no SKUs left.
     */
    public function handle(Gallery $gallery, UploadedFile $upload, ?string $title = null, ?string $description = null): Photo
    {
        Validator::validate(['file' => $upload], ['file' => $this->uploadedPhotoRules()]);

        $path = $this->copyToLocalFile($upload);

        try {
            $exif = $this->exifReader->read($path);
            [$width, $height] = $this->dimensions($path, $exif->orientation);

            $photo = new Photo([
                'title' => filled($title) ? $title : $this->titleFromFilename($upload),
                'description' => filled($description) ? $description : null,
                'taken_at' => $exif->takenAt,
                'exif' => $exif->details === [] ? null : $exif->details,
                'width' => $width,
                'height' => $height,
            ]);

            $photo->gallery()->associate($gallery);
            $photo->sku = $gallery->issueSku();
            $photo->save();

            try {
                $photo->addMedia($path)
                    ->usingName($photo->title)
                    ->usingFileName($this->fileName($upload))
                    ->toMediaCollection(Photo::COLLECTION);
            } catch (Throwable $exception) {
                $photo->delete();

                throw $exception;
            }

            return $photo->refresh();
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }

    /**
     * Livewire keeps temporary uploads on its own disk, which can be remote, so
     * the upload is streamed into a local file that PHP can inspect.
     */
    private function copyToLocalFile(UploadedFile $upload): string
    {
        $path = tempnam(sys_get_temp_dir(), 'photo-');

        if ($path === false) {
            throw new RuntimeException('A temporary file for the uploaded image could not be created.');
        }

        $source = $upload instanceof TemporaryUploadedFile
            ? $upload->readStream()
            : fopen((string) $upload->getRealPath(), 'rb');

        $target = fopen($path, 'wb');

        try {
            if (! is_resource($source) || ! is_resource($target)) {
                throw new RuntimeException('The uploaded image could not be read.');
            }

            stream_copy_to_stream($source, $target);
        } catch (Throwable $exception) {
            if (is_file($path)) {
                unlink($path);
            }

            throw $exception;
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }

            if (is_resource($target)) {
                fclose($target);
            }
        }

        return $path;
    }

    /**
     * The displayed size of the image, taking a 90 degree EXIF rotation into account.
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function dimensions(string $path, int $orientation): array
    {
        $size = @getimagesize($path);

        if ($size === false) {
            return [null, null];
        }

        [$width, $height] = $size;

        return in_array($orientation, [6, 8], true) ? [$height, $width] : [$width, $height];
    }

    private function titleFromFilename(UploadedFile $upload): string
    {
        $title = Str::of(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME))
            ->replace(['_', '-'], ' ')
            ->squish()
            ->limit(120, '')
            ->toString();

        return $title === '' ? __('Untitled') : $title;
    }

    private function fileName(UploadedFile $upload): string
    {
        $name = Str::slug(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'photo';
        $extension = Str::lower($upload->getClientOriginalExtension() ?: (string) $upload->guessExtension());

        return $extension === '' ? $name : "{$name}.{$extension}";
    }
}
