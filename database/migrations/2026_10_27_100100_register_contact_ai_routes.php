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
        Permission::query()->whereIn('slug', ['GET_CONTACT_ID_AI', 'POST_CONTACT_ID_AI'])->delete();
        PermissionGroup::query()->where('slug', 'contacts.ai')->delete();
    }
};
