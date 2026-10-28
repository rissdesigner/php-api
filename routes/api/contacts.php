<?php

use App\Http\Controllers\ContactController;
use App\Http\Controllers\ContactInsightController;
use App\Http\Controllers\ContactLogController;
use Illuminate\Support\Facades\Route;

Route::get('/contacts', [ContactController::class, 'index']);
Route::get('/customers', [ContactController::class, 'customers']);
Route::post('/contact', [ContactController::class, 'store']);
Route::get('/contact/{contact}', [ContactController::class, 'show']);
Route::put('/contact/{contact}', [ContactController::class, 'update']);
Route::post('/contact/{contact}/status', [ContactController::class, 'updateStatus']);
Route::delete('/contact/{contact}', [ContactController::class, 'destroy']);
Route::post('/contact/{contact}/image', [ContactController::class, 'storeImage']);
Route::delete('/contact/{contact}/image', [ContactController::class, 'destroyImage']);
Route::get('/contact/{contact}/logs', [ContactLogController::class, 'index']);
Route::post('/contact/{contact}/log', [ContactLogController::class, 'store']);
Route::get('/contact/{contact}/log/{log}', [ContactLogController::class, 'show']);
Route::put('/contact/{contact}/log/{log}', [ContactLogController::class, 'update']);
Route::delete('/contact/{contact}/log/{log}', [ContactLogController::class, 'destroy']);
Route::post('/contact/{contact}/log/{log}/attachment', [ContactLogController::class, 'storeAttachment']);
Route::delete('/contact/{contact}/log/{log}/attachment/{attachment}', [ContactLogController::class, 'destroyAttachment']);
Route::post('/contact/{contact}/log/{log}/reaction', [ContactLogController::class, 'storeReaction']);
Route::delete('/contact/{contact}/log/{log}/reaction', [ContactLogController::class, 'destroyReaction']);
Route::get('/contact/{contact}/log/{log}/reactions', [ContactLogController::class, 'indexReactions']);
Route::get('/contact/{contact}/ai/{type}', [ContactInsightController::class, 'show']);
Route::post('/contact/{contact}/ai/{type}', [ContactInsightController::class, 'store'])
    ->middleware('throttle:10,1');
