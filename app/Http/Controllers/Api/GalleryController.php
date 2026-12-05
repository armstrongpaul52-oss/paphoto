<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\GalleryResource;
use App\Models\Gallery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GalleryController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return GalleryResource::collection(Gallery::query()->ordered()->withCount('photos')->get());
    }

    /**
     * Create a gallery. With a password it becomes a client gallery, without one it is public.
     * The code is the prefix of every image SKU, so it cannot be changed afterwards.
     */
    public function store(Request $request): JsonResponse
    {
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'regex:/^[A-Z0-9]{2,6}$/', Rule::unique(Gallery::class, 'code')],
            'description' => ['nullable', 'string', 'max:500'],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'allow_downloads' => ['sometimes', 'boolean'],
        ], [
            'code.regex' => __('Use two to six capital letters or digits, for example PEO.'),
        ]);

        $gallery = Gallery::query()->create([
            'name' => $validated['name'],
            'slug' => Gallery::uniqueSlug($validated['name']),
            'code' => $validated['code'],
            'description' => filled($validated['description'] ?? null) ? $validated['description'] : null,
            'password' => filled($validated['password'] ?? null) ? $validated['password'] : null,
            'allow_downloads' => (bool) ($validated['allow_downloads'] ?? false),
            'sort_order' => ((int) Gallery::query()->max('sort_order')) + 1,
        ]);

        return (new GalleryResource($gallery))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Edit a gallery. A password that is sent replaces the current one. The password is only
     * removed (making the gallery public) when remove_password is true, so an empty value
     * can never open a client gallery by accident.
     */
    public function update(Request $request, Gallery $gallery): GalleryResource
    {
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'password' => [
                'nullable', 'string', 'min:6', 'max:100',
                Rule::prohibitedIf(fn (): bool => $request->boolean('remove_password')),
            ],
            'remove_password' => ['sometimes', 'boolean'],
            'allow_downloads' => ['sometimes', 'boolean'],
        ]);

        $gallery->fill(array_filter([
            'name' => $validated['name'] ?? null,
        ], filled(...)));

        if (array_key_exists('description', $validated)) {
            $gallery->description = filled($validated['description']) ? $validated['description'] : null;
        }

        if (array_key_exists('allow_downloads', $validated)) {
            $gallery->allow_downloads = (bool) $validated['allow_downloads'];
        }

        if (($validated['remove_password'] ?? false) === true) {
            $gallery->password = null;
        } elseif (filled($validated['password'] ?? null)) {
            $gallery->password = $validated['password'];
        }

        $gallery->save();

        return new GalleryResource($gallery->loadCount('photos'));
    }
}
