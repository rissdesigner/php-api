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
            'POST_QUOTE_ID_EMAIL',
            'POST_INVOICE_ID_EMAIL',
        ])->delete();
    }
};
