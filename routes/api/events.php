<?php

use App\Http\Controllers\EventController;
use App\Http\Controllers\EventTimerController;
use App\Http\Controllers\EventTypeController;
use Illuminate\Support\Facades\Route;

Route::get('/events', [EventController::class, 'index']);
Route::post('/event', [EventController::class, 'store']);
Route::get('/event/{event}', [EventController::class, 'show']);
Route::put('/event/{event}', [EventController::class, 'update']);
Route::post('/event/{event}/status', [EventController::class, 'updateStatus']);
Route::delete('/event/{event}', [EventController::class, 'destroy']);
Route::get('/event-timer/active', [EventTimerController::class, 'active']);
Route::post('/event/{event}/timer/start', [EventTimerController::class, 'start']);
Route::post('/event/{event}/timer/pause', [EventTimerController::class, 'pause']);
Route::post('/event/{event}/timer/sync', [EventTimerController::class, 'sync']);
Route::get('/event/{event}/time-logs', [EventTimerController::class, 'logs']);
Route::get('/event-types', [EventTypeController::class, 'index']);
