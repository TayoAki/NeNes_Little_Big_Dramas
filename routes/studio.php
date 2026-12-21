<?php

use App\Http\Controllers\CaptionController;
use App\Http\Controllers\StreamController;
use App\Http\Controllers\StudioController as Studio;
use Illuminate\Support\Facades\Route;

foreach (['admin', 'creator'] as $portal) {
    Route::get("/$portal/login", [Studio::class, 'login'])->defaults('portal', $portal);
    Route::post("/$portal/login", [Studio::class, 'authenticate'])->defaults('portal', $portal)->middleware('throttle:signin');
}
Route::get('/stream/{asset}', [StreamController::class, 'playback'])->whereNumber('asset')->middleware('throttle:viewer');
Route::get('/media/{asset}', [Studio::class, 'media'])->whereNumber('asset');

Route::middleware('auth')->group(function () {
    Route::get('/admin/setup', [Studio::class, 'setup']);
    Route::post('/admin/setup', [Studio::class, 'activate'])->middleware('throttle:5,1');
    Route::middleware('can:admin')->group(function () {
        Route::get('/admin', [Studio::class, 'admin']);
        Route::post('/admin/members/{id}', [Studio::class, 'role'])->whereNumber('id');
        Route::post('/admin/series/{id}', [Studio::class, 'review'])->whereNumber('id');
    });
    Route::middleware('can:studio')->group(function () {
        Route::post('/creator/series/{id}/stream', [StreamController::class, 'begin'])->whereNumber('id')->middleware('throttle:12,1');
        Route::post('/creator/series/{id}/stream/{asset}', [StreamController::class, 'status'])->whereNumber(['id', 'asset'])->middleware('throttle:40,1');
        Route::get('/creator', [Studio::class, 'creator']);
        Route::post('/creator/series', [Studio::class, 'create'])->middleware('throttle:20,1');
        Route::get('/creator/series/{id}', [Studio::class, 'edit'])->whereNumber('id');
        Route::post('/creator/series/{id}', [Studio::class, 'save'])->whereNumber('id')->middleware('throttle:50,1');
    });
});

Route::get('/captions/{asset}/{lang}.vtt', [CaptionController::class, 'show'])->whereNumber('asset');
Route::post('/creator/series/{id}/captions/{asset}', [CaptionController::class, 'save'])->whereNumber(['id', 'asset'])->middleware(['auth', 'can:studio', 'throttle:30,1']);
