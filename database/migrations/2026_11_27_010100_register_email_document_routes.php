<?php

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
        PermissionRoute::query()
            ->where(function ($query): void {
                $query->where(fn ($nested) => $nested->where('method', 'POST')->where('uri', 'email/draft'))
                    ->orWhere(fn ($nested) => $nested->where('method', 'GET')->where('uri', 'catalogs/users'))
                    ->orWhere(fn ($nested) => $nested->where('method', 'GET')->where('uri', 'email/{email}/attachment/{attachment}'));
            })
            ->delete();
    }
};
