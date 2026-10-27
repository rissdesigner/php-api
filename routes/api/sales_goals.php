<?php

use App\Http\Controllers\SalesGoalController;
use App\Http\Controllers\SalesGoalPaymentController;
use Illuminate\Support\Facades\Route;

// Get all metrics - configured in the SalesMetric enum
Route::get('/sales-goal-metrics', [SalesGoalController::class, 'metrics']);

// Get summary for a period
Route::get('/sales-goals/summary', [SalesGoalController::class, 'summary']);

// Get compliance for a user and period (TopBar)
Route::get('/sales-goals/compliance', [SalesGoalController::class, 'compliance']);

// Manage sales goals
Route::get('/sales-goals', [SalesGoalController::class, 'index']);
Route::post('/sales-goal', [SalesGoalController::class, 'store']);
Route::post('/sales-goal/close', [SalesGoalPaymentController::class, 'store']);
Route::get('/sales-goal/{salesGoal}', [SalesGoalController::class, 'show']);
Route::put('/sales-goal/{salesGoal}', [SalesGoalController::class, 'update']);
Route::delete('/sales-goal/{salesGoal}', [SalesGoalController::class, 'destroy']);

// Manage sales goal payments
Route::get('/sales-goal-payments', [SalesGoalPaymentController::class, 'index']);
Route::get('/sales-goal-payment/{salesGoalPayment}', [SalesGoalPaymentController::class, 'show']);
Route::delete('/sales-goal-payment/{salesGoalPayment}', [SalesGoalPaymentController::class, 'destroy']);
