<?php

use App\Http\Controllers\AccountsReceivableReportController;
use App\Http\Controllers\OpportunityFollowUpReportController;
use App\Http\Controllers\SalesReportController;
use App\Http\Controllers\SellersReportController;
use App\Services\Reports\SellersReport;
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

Route::get('/reports/accounts-receivable', [AccountsReceivableReportController::class, 'index']);
Route::get('/reports/accounts-receivable/summary', [AccountsReceivableReportController::class, 'summary']);
Route::get('/reports/accounts-receivable/{contact}', [AccountsReceivableReportController::class, 'show'])
    ->whereNumber('contact');

Route::get('/reports/sellers', [SellersReportController::class, 'index']);
Route::get('/reports/sellers/summary', [SellersReportController::class, 'summary']);
Route::get('/reports/sellers/{user}/{records}', [SellersReportController::class, 'show'])
    ->whereNumber('user')
    ->whereIn('records', SellersReport::RECORDS);
