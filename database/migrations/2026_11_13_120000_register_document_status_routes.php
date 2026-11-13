<?php

use App\Models\PermissionRoute;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;

/**
 * Quotes, invoices and payments get a status-only endpoint (used from their detail pages),
 * granted by the same permission that edits each document.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        PermissionRoute::query()
            ->where('method', 'POST')
            ->whereIn('uri', [
                'quote/{quote}/status',
                'invoice/{invoice}/status',
                'payment/{payment}/status',
            ])
            ->delete();
    }
};
