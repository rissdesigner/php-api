<?php

use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/profiles', [ProfileController::class, 'index']);
Route::post('/profile', [ProfileController::class, 'store']);
Route::get('/profile/{profile}', [ProfileController::class, 'show']);
Route::put('/profile/{profile}', [ProfileController::class, 'update']);
Route::delete('/profile/{profile}', [ProfileController::class, 'destroy']);
Route::post('/profile/{profile}/users', [ProfileController::class, 'attachUsers']);
Route::delete('/profile/{profile}/users/{user}', [ProfileController::class, 'detachUser']);
