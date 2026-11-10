<?php

use App\Http\Controllers\ContactBusinessController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\LostReasonController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\TaxController;
use Illuminate\Support\Facades\Route;

Route::prefix('catalogs')->group(function () {
    Route::get('/countries', [CountryController::class, 'index']);
    Route::get('/states', [StateController::class, 'index']);
    Route::get('/contact-businesses', [ContactBusinessController::class, 'index']);
    Route::get('/currencies', [CurrencyController::class, 'index']);
    Route::get('/products', [ProductController::class, 'catalog']);
    Route::get('/taxes', [TaxController::class, 'index']);
    Route::get('/lost-reasons', [LostReasonController::class, 'index']);
});

Route::get('/products', [ProductController::class, 'index']);
Route::post('/product', [ProductController::class, 'store']);
Route::get('/product/{product}', [ProductController::class, 'show']);
Route::put('/product/{product}', [ProductController::class, 'update']);
Route::delete('/product/{product}', [ProductController::class, 'destroy']);
