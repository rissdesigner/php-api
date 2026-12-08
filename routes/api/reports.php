<?php

use App\Http\Controllers\OpportunityFollowUpReportController;
use App\Http\Controllers\SalesReportController;
use Illuminate\Support\Facades\Route;

Route::get('/reports/opportunity-follow-up', [OpportunityFollowUpReportController::class, 'index']);
Route::get('/reports/opportunity-follow-up/summary', [OpportunityFollowUpReportController::class, 'summary']);
Route::get('/reports/opportunity-follow-up/{opportunity}', [OpportunityFollowUpReportController::class, 'show'])
    ->whereNumber('opportunity');

Route::get('/reports/sales/summary', [SalesReportController::class, 'summary']);
Route::get('/reports/sales/invoices', [SalesReportController::class, 'invoices']);
Route::get('/reports/sales/invoices/{invoice}/payments', [SalesReportController::class, 'invoicePayments'])
    ->whereNumber('invoice');
Route::get('/reports/sales/payments', [SalesReportController::class, 'payments']);
