<?php

use App\Http\Controllers\AssistantConversationController;
use Illuminate\Support\Facades\Route;

Route::get('/assistant/conversations', [AssistantConversationController::class, 'index']);
Route::post('/assistant/conversation', [AssistantConversationController::class, 'store'])
    ->middleware('throttle:10,1');
Route::get('/assistant/conversation/{conversation}', [AssistantConversationController::class, 'show']);
Route::post('/assistant/conversation/{conversation}/message', [AssistantConversationController::class, 'message'])
    ->middleware('throttle:10,1');
Route::delete('/assistant/conversation/{conversation}', [AssistantConversationController::class, 'destroy']);
