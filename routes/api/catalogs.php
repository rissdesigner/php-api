<?php

use App\Http\Controllers\CompanyController;
use App\Http\Controllers\ContactBusinessController;
use App\Http\Controllers\ContactOriginController;
use App\Http\Controllers\CountryController;
use App\Http\Controllers\CurrencyController;
use App\Http\Controllers\EmailController;
use App\Http\Controllers\LostReasonController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\StateController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('catalogs')->group(function () {
    Route::get('/countries', [CountryController::class, 'catalog']);
    Route::get('/states', [StateController::class, 'catalog']);
    Route::get('/contact-businesses', [ContactBusinessController::class, 'catalog']);
    Route::get('/contact-origins', [ContactOriginController::class, 'catalog']);
    Route::get('/currencies', [CurrencyController::class, 'catalog']);
    Route::get('/products', [ProductController::class, 'catalog']);
    Route::get('/taxes', [TaxController::class, 'catalog']);
    Route::get('/lost-reasons', [LostReasonController::class, 'catalog']);
    Route::get('/companies', [CompanyController::class, 'catalog']);
    Route::get('/users', [UserController::class, 'catalog']);
    Route::get('/emails', [EmailController::class, 'catalog']);
});

Route::get('/currencies', [CurrencyController::class, 'index']);
Route::post('/currency', [CurrencyController::class, 'store']);
Route::get('/currency/{currency}', [CurrencyController::class, 'show']);
Route::put('/currency/{currency}', [CurrencyController::class, 'update']);
Route::delete('/currency/{currency}', [CurrencyController::class, 'destroy']);

Route::get('/products', [ProductController::class, 'index']);
Route::post('/product', [ProductController::class, 'store']);
Route::get('/product/{product}', [ProductController::class, 'show']);
Route::put('/product/{product}', [ProductController::class, 'update']);
Route::delete('/product/{product}', [ProductController::class, 'destroy']);

Route::get('/countries', [CountryController::class, 'index']);
Route::post('/country', [CountryController::class, 'store']);
Route::get('/country/{country}', [CountryController::class, 'show']);
Route::put('/country/{country}', [CountryController::class, 'update']);
Route::delete('/country/{country}', [CountryController::class, 'destroy']);

Route::get('/states', [StateController::class, 'index']);
Route::post('/state', [StateController::class, 'store']);
Route::get('/state/{state}', [StateController::class, 'show']);
Route::put('/state/{state}', [StateController::class, 'update']);
Route::delete('/state/{state}', [StateController::class, 'destroy']);

Route::get('/taxes', [TaxController::class, 'index']);
Route::post('/tax', [TaxController::class, 'store']);
Route::get('/tax/{tax}', [TaxController::class, 'show']);
Route::put('/tax/{tax}', [TaxController::class, 'update']);
Route::delete('/tax/{tax}', [TaxController::class, 'destroy']);

Route::get('/contact-businesses', [ContactBusinessController::class, 'index']);
Route::post('/contact-business', [ContactBusinessController::class, 'store']);
Route::get('/contact-business/{contactBusiness}', [ContactBusinessController::class, 'show']);
Route::put('/contact-business/{contactBusiness}', [ContactBusinessController::class, 'update']);
Route::delete('/contact-business/{contactBusiness}', [ContactBusinessController::class, 'destroy']);

Route::get('/lost-reasons', [LostReasonController::class, 'index']);
Route::post('/lost-reason', [LostReasonController::class, 'store']);
Route::get('/lost-reason/{lostReason}', [LostReasonController::class, 'show']);
Route::put('/lost-reason/{lostReason}', [LostReasonController::class, 'update']);
Route::delete('/lost-reason/{lostReason}', [LostReasonController::class, 'destroy']);

Route::get('/contact-origins', [ContactOriginController::class, 'index']);
Route::post('/contact-origin', [ContactOriginController::class, 'store']);
Route::get('/contact-origin/{contactOrigin}', [ContactOriginController::class, 'show']);
Route::put('/contact-origin/{contactOrigin}', [ContactOriginController::class, 'update']);
Route::delete('/contact-origin/{contactOrigin}', [ContactOriginController::class, 'destroy']);

Route::get('/companies', [CompanyController::class, 'index']);
Route::post('/company', [CompanyController::class, 'store']);
Route::get('/company/{company}', [CompanyController::class, 'show']);
Route::put('/company/{company}', [CompanyController::class, 'update']);
Route::delete('/company/{company}', [CompanyController::class, 'destroy']);
Route::post('/company/{company}/image', [CompanyController::class, 'storeImage']);
Route::delete('/company/{company}/image', [CompanyController::class, 'destroyImage']);
