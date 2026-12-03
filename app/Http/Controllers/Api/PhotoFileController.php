<?php

namespace App\Http\Controllers\Api;

use App\Actions\Photos\ReplacePhotoFile;
use App\Concerns\PhotoValidationRules;
use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Models\Photo;
use Illuminate\Http\Request;

class PhotoFileController extends Controller
{
    use PhotoValidationRules;

    /**
     * Replace the image file of a photo, keeping its SKU, title, description and gallery.
     */
    public function __invoke(Request $request, Photo $photo, ReplacePhotoFile $replacePhotoFile): PhotoResource
    {
        $request->validate(['file' => $this->uploadedPhotoRules()]);

        return new PhotoResource($replacePhotoFile->handle($photo, $request->file('file'))->load('gallery'));
    }
}
