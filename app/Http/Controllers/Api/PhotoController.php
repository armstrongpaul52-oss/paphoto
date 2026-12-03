<?php

namespace App\Http\Controllers\Api;

use App\Actions\Photos\StorePhoto;
use App\Concerns\PhotoValidationRules;
use App\Http\Controllers\Controller;
use App\Http\Resources\PhotoResource;
use App\Models\Gallery;
use App\Models\Photo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class PhotoController extends Controller
{
    use PhotoValidationRules;

    /**
     * The images, newest first. Filter by gallery, or fetch particular images with
     * a comma separated list of ids (the plug-in uses that to check what the site holds).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate([
            'gallery_id' => ['nullable', 'integer'],
            'ids' => ['nullable', 'string', 'max:5000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $query = Photo::query()->with('gallery')->orderByDesc('id');

        if (filled($validated['gallery_id'] ?? null)) {
            $query->where('gallery_id', (int) $validated['gallery_id']);
        }

        if (filled($validated['ids'] ?? null)) {
            $query->whereKey(array_filter(array_map('intval', explode(',', $validated['ids']))));
        }

        return PhotoResource::collection($query->paginate((int) ($validated['per_page'] ?? 100))->withQueryString());
    }

    public function show(Photo $photo): PhotoResource
    {
        return new PhotoResource($photo->load('gallery'));
    }

    public function store(Request $request, StorePhoto $storePhoto): JsonResponse
    {
        $validated = $request->validate([
            'gallery_id' => ['required', 'integer', Rule::exists('galleries', 'id')],
            'title' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:2000'],
            'file' => $this->uploadedPhotoRules(),
        ]);

        $photo = $storePhoto->handle(
            Gallery::query()->findOrFail((int) $validated['gallery_id']),
            $request->file('file'),
            $validated['title'] ?? null,
            $validated['description'] ?? null,
        );

        return (new PhotoResource($photo->load('gallery')))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(Request $request, Photo $photo): PhotoResource
    {
        $validated = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'gallery_id' => ['sometimes', 'required', 'integer', Rule::exists('galleries', 'id')],
            'taken_at' => ['sometimes', 'nullable', 'date'],
        ]);

        if (array_key_exists('taken_at', $validated)) {
            $validated['taken_at'] = filled($validated['taken_at']) ? Carbon::parse($validated['taken_at']) : null;
        }

        $photo->update($validated);

        return new PhotoResource($photo->refresh()->load('gallery'));
    }

    public function destroy(Photo $photo): Response
    {
        $photo->delete();

        return response()->noContent();
    }
}
