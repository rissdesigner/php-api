<?php

use App\Http\Controllers\StatusController;
use Illuminate\Support\Facades\Route;

Route::get('/statuses', [StatusController::class, 'index']);
Route::get('/statuses/{statusType}', [StatusController::class, 'byType'])
    ->whereIn('statusType', ['contact', 'opportunity', 'quote', 'invoice', 'payment', 'event']);
Route::post('/status', [StatusController::class, 'store']);
Route::get('/status/{status}', [StatusController::class, 'show']);
Route::put('/status/{status}', [StatusController::class, 'update']);
Route::delete('/status/{status}', [StatusController::class, 'destroy']);
