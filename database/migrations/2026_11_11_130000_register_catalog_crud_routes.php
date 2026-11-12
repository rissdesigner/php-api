<?php

use App\Models\Permission;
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
        Permission::query()->whereIn('slug', [
            'MANAGE_COUNTRIES',
            'MANAGE_STATES',
            'MANAGE_TAXES',
            'MANAGE_CONTACT_BUSINESSES',
            'MANAGE_LOST_REASONS',
        ])->delete();
    }
};
