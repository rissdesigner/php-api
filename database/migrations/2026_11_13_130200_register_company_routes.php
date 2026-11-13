<?php

use App\Models\Permission;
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
        Permission::query()->where('slug', 'MANAGE_COMPANIES')->forceDelete();
        PermissionRoute::query()->where('uri', 'catalogs/companies')->delete();
    }
};
