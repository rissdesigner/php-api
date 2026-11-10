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
            'GET_ASSISTANT_CONVERSATIONS',
            'POST_ASSISTANT_CONVERSATION',
            'DELETE_ASSISTANT_CONVERSATION_ID',
        ])->delete();
        PermissionGroup::query()->where('slug', 'assistant')->delete();
    }
};
