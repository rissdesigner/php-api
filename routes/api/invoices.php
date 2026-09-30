<?php

use App\Http\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/invoices', [InvoiceController::class, 'index']);
Route::post('/invoice', [InvoiceController::class, 'store']);
Route::get('/invoice/{invoice}', [InvoiceController::class, 'show']);
Route::put('/invoice/{invoice}', [InvoiceController::class, 'update']);
Route::delete('/invoice/{invoice}', [InvoiceController::class, 'destroy']);
