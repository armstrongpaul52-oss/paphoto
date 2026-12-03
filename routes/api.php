<?php

use App\Http\Controllers\Api\GalleryController;
use App\Http\Controllers\Api\PhotoController;
use App\Http\Controllers\Api\PhotoFileController;
use App\Http\Controllers\Api\PingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Lightroom / admin API
|--------------------------------------------------------------------------
|
| Used by the Lightroom Classic plug-in. Every request needs an admin's API
| token, created under Settings > API tokens, sent as a bearer token.
|
*/

Route::middleware(['auth:sanctum', 'can:access-admin'])
    ->prefix('v1')
    ->name('api.')
    ->group(function () {
        Route::get('ping', PingController::class)->name('ping');

        Route::get('galleries', [GalleryController::class, 'index'])->name('galleries.index');
        Route::post('galleries', [GalleryController::class, 'store'])->name('galleries.store');
        Route::patch('galleries/{gallery:id}', [GalleryController::class, 'update'])->name('galleries.update');

        Route::get('photos', [PhotoController::class, 'index'])->name('photos.index');
        Route::post('photos', [PhotoController::class, 'store'])->name('photos.store');
        Route::get('photos/{photo}', [PhotoController::class, 'show'])->name('photos.show');
        Route::patch('photos/{photo}', [PhotoController::class, 'update'])->name('photos.update');
        Route::delete('photos/{photo}', [PhotoController::class, 'destroy'])->name('photos.destroy');
        Route::post('photos/{photo}/file', PhotoFileController::class)->name('photos.file');
    });
