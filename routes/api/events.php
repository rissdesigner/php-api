<?php

use App\Http\Controllers\EventController;
use App\Http\Controllers\EventTypeController;
use Illuminate\Support\Facades\Route;

Route::get('/events', [EventController::class, 'index']);
Route::post('/event', [EventController::class, 'store']);
Route::get('/event/{event}', [EventController::class, 'show']);
Route::put('/event/{event}', [EventController::class, 'update']);
Route::post('/event/{event}/status', [EventController::class, 'updateStatus']);
Route::delete('/event/{event}', [EventController::class, 'destroy']);
Route::get('/event-types', [EventTypeController::class, 'index']);
