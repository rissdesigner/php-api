<?php

use App\Http\Controllers\OpportunityController;
use Illuminate\Support\Facades\Route;

Route::get('/opportunities', [OpportunityController::class, 'index']);
Route::post('/opportunity', [OpportunityController::class, 'store']);
Route::get('/opportunity/{opportunity}', [OpportunityController::class, 'show']);
Route::put('/opportunity/{opportunity}', [OpportunityController::class, 'update']);
Route::post('/opportunity/{opportunity}/status', [OpportunityController::class, 'updateStatus']);
Route::delete('/opportunity/{opportunity}', [OpportunityController::class, 'destroy']);
