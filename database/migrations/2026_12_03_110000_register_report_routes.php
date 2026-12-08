<?php

use App\Models\Permission;
use App\Models\PermissionGroup;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;

// Reports group: GET_REPORT_OPPORTUNITY_FOLLOW_UP with the opportunity follow-up report and its filter catalogs.
return new class extends Migration
{
    public function up(): void
    {
        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        Permission::query()->where('slug', 'GET_REPORT_OPPORTUNITY_FOLLOW_UP')->forceDelete();
        PermissionGroup::query()->where('slug', 'reports')->delete();
    }
};
