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
        Permission::query()
            ->whereIn('slug', [
                'QUOTE_APPLY_DISCOUNT',
                'QUOTE_EDIT_PRICE',
                'POST_QUOTE_ID_CLONE',
            ])
            ->forceDelete();
    }
};
