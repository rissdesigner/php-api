<?php

use App\Http\Controllers\UserController;
use App\Http\Controllers\UserLogController;
use Illuminate\Support\Facades\Route;

Route::get('/users', [UserController::class, 'index']);
Route::get('/users/logins', [UserController::class, 'logins']);
Route::post('/user', [UserController::class, 'store']);
Route::get('/user/{user}', [UserController::class, 'show']);
Route::put('/user/{user}', [UserController::class, 'update']);
Route::delete('/user/{user}', [UserController::class, 'destroy']);
Route::post('/user/{user}/image', [UserController::class, 'storeImage']);
Route::delete('/user/{user}/image', [UserController::class, 'destroyImage']);
Route::put('/user/{user}/password', [UserController::class, 'updatePassword']);
Route::post('/user/{user}/config', [UserController::class, 'updateConfig']);
Route::get('/user/{user}/email-signature/default', [UserController::class, 'defaultEmailSignature']);
Route::post('/user/{user}/permissions', [UserController::class, 'syncPermissions']);
Route::get('/user/{user}/logs', [UserLogController::class, 'index']);
Route::post('/user/{user}/log', [UserLogController::class, 'store']);
Route::get('/user/{user}/log/{log}', [UserLogController::class, 'show']);
Route::put('/user/{user}/log/{log}', [UserLogController::class, 'update']);
Route::delete('/user/{user}/log/{log}', [UserLogController::class, 'destroy']);
Route::post('/user/{user}/log/{log}/attachment', [UserLogController::class, 'storeAttachment']);
Route::delete('/user/{user}/log/{log}/attachment/{attachment}', [UserLogController::class, 'destroyAttachment']);
Route::post('/user/{user}/log/{log}/reaction', [UserLogController::class, 'storeReaction']);
Route::delete('/user/{user}/log/{log}/reaction', [UserLogController::class, 'destroyReaction']);
Route::get('/user/{user}/log/{log}/reactions', [UserLogController::class, 'indexReactions']);
