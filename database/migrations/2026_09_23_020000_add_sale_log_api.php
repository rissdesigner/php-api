<?php

use App\Models\Permission;
use App\Models\PermissionGroup;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_logs', function (Blueprint $table) {
            $table->string('name', 300)->change();
        });

        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        $slugs = ['GET_SALE_ID_LOGS', 'POST_SALE_ID_LOG', 'DELETE_SALE_ID_LOG_ID'];

        Permission::query()->whereIn('slug', $slugs)->delete();
        PermissionGroup::query()->where('slug', 'opportunities.logs')->delete();

        Schema::table('sale_logs', function (Blueprint $table) {
            $table->string('name', 255)->change();
        });
    }
};
