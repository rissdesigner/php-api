<?php

use App\Http\Controllers\DocumentEmailController;
use App\Http\Controllers\InvoiceController;
use Illuminate\Support\Facades\Route;

Route::get('/invoices', [InvoiceController::class, 'index']);
Route::post('/invoice', [InvoiceController::class, 'store']);
Route::get('/invoice/{invoice}', [InvoiceController::class, 'show']);
Route::get('/invoice/{invoice}/pdf', [InvoiceController::class, 'pdf']);
Route::post('/invoice/{invoice}/email/draft', [DocumentEmailController::class, 'draftInvoice'])
    ->middleware('throttle:10,1');
Route::put('/invoice/{invoice}', [InvoiceController::class, 'update']);
Route::post('/invoice/{invoice}/status', [InvoiceController::class, 'updateStatus']);
Route::delete('/invoice/{invoice}', [InvoiceController::class, 'destroy']);
Route::post('/invoice/{invoice}/attachment', [InvoiceController::class, 'storeAttachment']);
Route::delete('/invoice/{invoice}/attachment/{attachment}', [InvoiceController::class, 'destroyAttachment']);
