<?php

use App\Http\Controllers\SalesGoalController;
use App\Http\Controllers\SalesGoalPaymentController;
use Illuminate\Support\Facades\Route;

Route::get('/sales-goal-metrics', [SalesGoalController::class, 'metrics']);
Route::get('/sales-goals/summary', [SalesGoalController::class, 'summary']);
Route::get('/sales-goals/compliance', [SalesGoalController::class, 'compliance']);
Route::get('/sales-goals', [SalesGoalController::class, 'index']);
Route::post('/sales-goal', [SalesGoalController::class, 'store']);
Route::post('/sales-goal/close', [SalesGoalPaymentController::class, 'store']);
Route::get('/sales-goal/{salesGoal}', [SalesGoalController::class, 'show']);
Route::put('/sales-goal/{salesGoal}', [SalesGoalController::class, 'update']);
Route::delete('/sales-goal/{salesGoal}', [SalesGoalController::class, 'destroy']);
Route::get('/sales-goal-payments', [SalesGoalPaymentController::class, 'index']);
Route::get('/sales-goal-payment/{salesGoalPayment}', [SalesGoalPaymentController::class, 'show']);
Route::delete('/sales-goal-payment/{salesGoalPayment}', [SalesGoalPaymentController::class, 'destroy']);
