<?php

namespace App\Actions\Photos;

use App\Concerns\PhotoValidationRules;
use App\Models\Photo;
use App\Support\ExifReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReplacePhotoFile
{
    use PhotoValidationRules;

    public function __construct(private ExifReader $exifReader) {}

    /**
     * Swap the image file of a photo, for example after it was edited again in Lightroom.
     *
     * The photo keeps its SKU, title, description and gallery. Its size and camera
     * details are read again from the new file, and the thumbnail and large versions
     * are regenerated. A capture date already set on the photo is kept.
     *
     * @throws ValidationException When the file is not a suitable image.
     */
    public function handle(Photo $photo, UploadedFile $upload): Photo
    {
        Validator::validate(['file' => $upload], ['file' => $this->uploadedPhotoRules()]);

        $path = (string) $upload->getRealPath();
        $exif = $this->exifReader->read($path);
        $size = @getimagesize($path);

        [$width, $height] = $size === false ? [null, null] : $size;

        if ($size !== false && in_array($exif->orientation, [6, 8], true)) {
            [$width, $height] = [$height, $width];
        }

        $photo->addMedia($path)
            ->preservingOriginal()
            ->usingName($photo->title)
            ->usingFileName($this->fileName($upload))
            ->toMediaCollection(Photo::COLLECTION);

        $photo->forceFill([
            'width' => $width,
            'height' => $height,
            'exif' => $exif->details === [] ? $photo->exif : $exif->details,
            'taken_at' => $photo->taken_at ?? $exif->takenAt,
        ])->save();

        return $photo->refresh();
    }

    private function fileName(UploadedFile $upload): string
    {
        $name = Str::slug(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'photo';
        $extension = Str::lower($upload->getClientOriginalExtension() ?: (string) $upload->guessExtension());

        return $extension === '' ? $name : "{$name}.{$extension}";
    }
}
