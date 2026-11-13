<?php

use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentMethodController;
use Illuminate\Support\Facades\Route;

Route::get('/payments', [PaymentController::class, 'index']);
Route::post('/payment', [PaymentController::class, 'store']);
Route::get('/payment/{payment}', [PaymentController::class, 'show']);
Route::put('/payment/{payment}', [PaymentController::class, 'update']);
Route::post('/payment/{payment}/status', [PaymentController::class, 'updateStatus']);
Route::delete('/payment/{payment}', [PaymentController::class, 'destroy']);
Route::get('/payment-methods', [PaymentMethodController::class, 'index']);
