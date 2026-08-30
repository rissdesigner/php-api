<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ContactBusinessController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactStatusController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    Route::get('/contacts', [ContactController::class, 'index']);
    Route::get('/customers', [ContactController::class, 'customers']);
    Route::get('/contact-businesses', [ContactBusinessController::class, 'index']);
    Route::get('/contact-statuses', [ContactStatusController::class, 'index']);
    Route::get('/countries', [CountryController::class, 'index']);
    Route::get('/states', [StateController::class, 'index']);
    Route::post('/contact', [ContactController::class, 'store']);
    Route::get('/contact/{contact}', [ContactController::class, 'show']);
    Route::put('/contact/{contact}', [ContactController::class, 'update']);
    Route::delete('/contact/{contact}', [ContactController::class, 'destroy']);
    Route::get('/users', [UserController::class, 'index']);
    Route::get('/users/logins', [UserController::class, 'logins']);
    Route::post('/user', [UserController::class, 'store']);
    Route::get('/user/{user}', [UserController::class, 'show']);
    Route::put('/user/{user}', [UserController::class, 'update']);
    Route::delete('/user/{user}', [UserController::class, 'destroy']);
    Route::post('/user/{user}/image', [UserController::class, 'storeImage']);
    Route::delete('/user/{user}/image', [UserController::class, 'destroyImage']);
    Route::post('/user/{user}/config', [UserController::class, 'updateConfig']);
});
