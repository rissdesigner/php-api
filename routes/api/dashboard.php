<?php

use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
Route::get('/dashboard/opportunities-by-status', [DashboardController::class, 'opportunitiesByStatus']);
Route::get('/dashboard/invoices-by-status', [DashboardController::class, 'invoicesByStatus']);
Route::get('/dashboard/top-customers', [DashboardController::class, 'topCustomers']);
Route::get('/dashboard/sellers', [DashboardController::class, 'sellers']);
Route::get('/dashboard/receivables', [DashboardController::class, 'receivables']);
Route::get('/dashboard/alerts', [DashboardController::class, 'alerts']);
Route::get('/dashboard/win-rate', [DashboardController::class, 'winRate']);
