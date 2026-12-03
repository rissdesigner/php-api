<?php

use App\Http\Controllers\EmailController;
use Illuminate\Support\Facades\Route;

Route::get('/emails', [EmailController::class, 'index']);
Route::post('/email/draft', [EmailController::class, 'draft']);
// Own prefix: unprefixed throttles share one counter per user with the AI endpoints.
Route::post('/email', [EmailController::class, 'store'])
    ->middleware('throttle:10,1,emails');
Route::get('/email/{email}/attachment/{attachment}', [EmailController::class, 'downloadAttachment']);
Route::get('/email/{email}', [EmailController::class, 'show']);
