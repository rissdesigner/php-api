<?php

use App\Http\Controllers\SaleController;
use App\Http\Controllers\SaleLogController;
use Illuminate\Support\Facades\Route;

Route::get('/sale/{sale}', [SaleController::class, 'show']);
Route::get('/sale/{sale}/logs', [SaleLogController::class, 'index']);
Route::post('/sale/{sale}/log', [SaleLogController::class, 'store']);
Route::get('/sale/{sale}/log/{log}', [SaleLogController::class, 'show']);
Route::put('/sale/{sale}/log/{log}', [SaleLogController::class, 'update']);
Route::delete('/sale/{sale}/log/{log}', [SaleLogController::class, 'destroy']);
Route::post('/sale/{sale}/log/{log}/attachment', [SaleLogController::class, 'storeAttachment']);
Route::delete('/sale/{sale}/log/{log}/attachment/{attachment}', [SaleLogController::class, 'destroyAttachment']);
Route::post('/sale/{sale}/log/{log}/reaction', [SaleLogController::class, 'storeReaction']);
Route::delete('/sale/{sale}/log/{log}/reaction', [SaleLogController::class, 'destroyReaction']);
Route::get('/sale/{sale}/log/{log}/reactions', [SaleLogController::class, 'indexReactions']);
