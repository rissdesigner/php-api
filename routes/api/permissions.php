<?php

use App\Http\Controllers\PermissionController;
use App\Http\Controllers\PermissionGroupController;
use Illuminate\Support\Facades\Route;

Route::get('/permission-groups', [PermissionGroupController::class, 'index']);
Route::get('/permissions', [PermissionController::class, 'index']);
Route::post('/permissions/assign', [PermissionController::class, 'assign']);
Route::get('/permission/{permission}', [PermissionController::class, 'show']);
Route::post('/permission/{permission}/users', [PermissionController::class, 'attachUser']);
Route::delete('/permission/{permission}/users/{user}', [PermissionController::class, 'detachUser']);
Route::post('/permission/{permission}/profiles', [PermissionController::class, 'attachProfile']);
Route::delete('/permission/{permission}/profiles/{profile}', [PermissionController::class, 'detachProfile']);
