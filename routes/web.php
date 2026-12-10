<?php

use App\Http\Controllers\UnsubscribeController;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::home')->name('home');
Route::livewire('galleries/{gallery}', 'pages::galleries.show')->name('galleries.show');
Route::livewire('about', 'pages::about')->name('about');
Route::livewire('contact', 'pages::contact')->name('contact');
Route::livewire('favorites', 'pages::favorites')->name('favorites');
Route::livewire('privacy', 'pages::privacy')->name('privacy');
Route::livewire('cookies', 'pages::cookies')->name('cookies');

Route::get('notifications/unsubscribe/{user}', UnsubscribeController::class)
    ->middleware('signed')
    ->name('notifications.unsubscribe');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('dashboard', 'pages::dashboard')->name('dashboard');
});

Route::middleware(['auth', 'verified', 'can:access-admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
        Route::livewire('photos', 'pages::admin.photos.index')->name('photos.index');
        Route::livewire('photos/upload', 'pages::admin.photos.upload')->name('photos.upload');
        Route::livewire('photos/{photo}/edit', 'pages::admin.photos.edit')->name('photos.edit');
        Route::livewire('galleries', 'pages::admin.galleries.index')->name('galleries.index');
        Route::livewire('users', 'pages::admin.users.index')->name('users.index');
        Route::livewire('notifications', 'pages::admin.notifications')->name('notifications.index');
    });

require __DIR__.'/settings.php';
