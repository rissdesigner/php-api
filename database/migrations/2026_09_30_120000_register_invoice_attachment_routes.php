<?php

use App\Models\PermissionRoute;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        PermissionRoute::query()
            ->whereIn('uri', ['invoice/{invoice}/attachment', 'invoice/{invoice}/attachment/{attachment}'])
            ->delete();
    }
};
