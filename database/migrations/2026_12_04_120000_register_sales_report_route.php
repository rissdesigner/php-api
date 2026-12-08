<?php

use App\Models\Permission;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;

// GET_REPORT_SALES: the sales of the period report and its filter catalogs.
return new class extends Migration
{
    public function up(): void
    {
        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        Permission::query()->where('slug', 'GET_REPORT_SALES')->forceDelete();
    }
};
