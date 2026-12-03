<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PingController extends Controller
{
    /**
     * Lets the Lightroom plug-in check the address and token it was given.
     */
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'name' => config('portfolio.name'),
            'user' => $request->user()?->name,
            'max_size_kb' => (int) config('portfolio.uploads.max_size_kb'),
            'extensions' => array_values((array) config('portfolio.uploads.extensions')),
        ]);
    }
}
