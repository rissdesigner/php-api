<?php

use App\Models\PermissionRoute;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;

// GET catalogs/emails (delivery status of sent emails) for POST_EMAIL.
return new class extends Migration
{
    public function up(): void
    {
        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        PermissionRoute::query()
            ->where('method', 'GET')
            ->where('uri', 'catalogs/emails')
            ->delete();
    }
};
