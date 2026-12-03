<?php

use App\Http\Controllers\DocumentEmailController;
use App\Http\Controllers\QuoteController;
use Illuminate\Support\Facades\Route;

Route::get('/quotes', [QuoteController::class, 'index']);
Route::post('/quote', [QuoteController::class, 'store']);
Route::post('/quote/{quote}/clone', [QuoteController::class, 'cloneQuote']);
Route::get('/quote/{quote}', [QuoteController::class, 'show']);
Route::get('/quote/{quote}/pdf', [QuoteController::class, 'pdf']);
Route::post('/quote/{quote}/email/draft', [DocumentEmailController::class, 'draftQuote'])
    ->middleware('throttle:10,1');
Route::put('/quote/{quote}', [QuoteController::class, 'update']);
Route::post('/quote/{quote}/status', [QuoteController::class, 'updateStatus']);
Route::delete('/quote/{quote}', [QuoteController::class, 'destroy']);
