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
        Permission::query()->whereIn('slug', [
            'GET_EMAILS',
            'POST_EMAIL',
        ])->delete();

        PermissionGroup::query()->where('slug', 'emails')->delete();
    }
};
