<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Gallery;
use Illuminate\Http\JsonResponse;

class GalleryController extends Controller
{
    public function index(): JsonResponse
    {
        $galleries = Gallery::query()->ordered()->withCount('photos')->get();

        return response()->json([
            'data' => $galleries->map(fn (Gallery $gallery): array => [
                'id' => $gallery->id,
                'name' => $gallery->name,
                'slug' => $gallery->slug,
                'code' => $gallery->code,
                'protected' => $gallery->isProtected(),
                'photos_count' => $gallery->photos_count,
            ])->all(),
        ]);
    }
}
