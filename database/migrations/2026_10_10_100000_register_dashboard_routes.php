<?php

use App\Models\Permission;
use App\Models\PermissionGroup;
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
        Permission::query()->where('slug', 'DASHBOARD_VIEW')->delete();
        PermissionGroup::query()->where('slug', 'dashboard')->delete();
    }
};
