<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\MediaController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/register', [UserController::class, 'register']);
Route::post('/login', [UserController::class, 'login']);

Route::get('/media/{path}', [MediaController::class, 'show'])->where('path', '.*');

Route::get('/openapi.yaml', static fn () => response()->file(
    base_path('openapi.yaml'),
    ['Content-Type' => 'application/yaml; charset=UTF-8']
));

Route::get('/events', [EventController::class, 'index']);
Route::get('/events/featured', [EventController::class, 'featured']);
Route::get('/events/{id}', [EventController::class, 'show'])->whereNumber('id');

// Authenticated routes (student & admin)
Route::middleware('api.auth')->group(function (): void {
    Route::get('/me', [UserController::class, 'me']);
    Route::post('/logout', [UserController::class, 'logout']);

    Route::get('/users/{id}', [UserController::class, 'show'])->whereNumber('id');
    Route::match(['put', 'patch', 'post'], '/users/{id}', [UserController::class, 'update'])->whereNumber('id');
    Route::post('/users/{id}/profile-picture', [UserController::class, 'updateProfilePicture'])->whereNumber('id');
    Route::delete('/users/{id}/profile-picture', [UserController::class, 'removeProfilePicture'])->whereNumber('id');

    Route::post('/events/{id}/register', [RegistrationController::class, 'store'])
        ->whereNumber('id');

    Route::get('/registrations', [RegistrationController::class, 'index']);
    Route::get('/registrations/{id}', [RegistrationController::class, 'show'])->whereNumber('id');
    Route::patch('/registrations/{id}/cancel', [RegistrationController::class, 'cancel'])
        ->whereNumber('id');

    // Admin-only routes
    Route::middleware('api.admin')->group(function (): void {
        Route::get('/admin/stats', [AdminController::class, 'stats']);

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');

        Route::post('/events', [EventController::class, 'store']);
        Route::match(['put', 'patch', 'post'], '/events/{id}', [EventController::class, 'update'])->whereNumber('id');
        Route::delete('/events/{id}', [EventController::class, 'destroy'])->whereNumber('id');

        Route::post('/registrations', [RegistrationController::class, 'storeDirect']);
        Route::match(['put', 'patch'], '/registrations/{id}', [RegistrationController::class, 'update'])->whereNumber('id');
        Route::delete('/registrations/{id}', [RegistrationController::class, 'destroy'])->whereNumber('id');
    });
});
