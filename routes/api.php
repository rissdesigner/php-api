<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:5,1');

Route::middleware(['auth:sanctum', 'permission'])->group(function () {
    require __DIR__.'/api/auth.php';
    require __DIR__.'/api/permissions.php';
    require __DIR__.'/api/profiles.php';
    require __DIR__.'/api/catalogs.php';
    require __DIR__.'/api/contacts.php';
    require __DIR__.'/api/statuses.php';
    require __DIR__.'/api/users.php';
    require __DIR__.'/api/opportunities.php';
    require __DIR__.'/api/quotes.php';
    require __DIR__.'/api/invoices.php';
    require __DIR__.'/api/emails.php';
    require __DIR__.'/api/payments.php';
    require __DIR__.'/api/events.php';
    require __DIR__.'/api/sales.php';
    require __DIR__.'/api/tags.php';
    require __DIR__.'/api/sales_goals.php';
    require __DIR__.'/api/dashboard.php';
    require __DIR__.'/api/reports.php';
    require __DIR__.'/api/assistant.php';
});
