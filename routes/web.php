<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ClipController;
use App\Http\Controllers\VideoController;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login']);
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('studio.auth')->group(function () {
    Route::get('/', [VideoController::class, 'dashboard'])->name('dashboard');
    Route::get('/videos', [VideoController::class, 'index'])->name('videos.index');
    Route::get('/videos/{video}', [VideoController::class, 'show'])->name('videos.show');
    Route::get('/videos/{video}/stream', [VideoController::class, 'stream'])->name('videos.stream');
    Route::get('/videos/{video}/clips', [VideoController::class, 'clips'])->name('videos.clips');
    Route::post('/videos/{video}/retry', [VideoController::class, 'retry'])->name('videos.retry');
    Route::delete('/videos/{video}', [VideoController::class, 'destroy'])->name('videos.destroy');

    Route::match(['post', 'patch'], '/videos/upload/{uploadId?}', [VideoController::class, 'upload'])->name('videos.upload');
    Route::delete('/videos/revert', [VideoController::class, 'revert'])->name('videos.revert');

    Route::post('/clips/{clip}/caption', [ClipController::class, 'applyCaption'])->name('clips.caption');
    Route::patch('/clips/{clip}', [ClipController::class, 'update'])->name('clips.update');
    Route::get('/clips/{clip}/download', [ClipController::class, 'download'])->name('clips.download');
    Route::get('/clips/{clip}/stream', [ClipController::class, 'stream'])->name('clips.stream');
    Route::delete('/clips/{clip}', [ClipController::class, 'destroy'])->name('clips.destroy');
});

Broadcast::routes(['middleware' => ['web', 'studio.auth']]);
