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
            ->whereIn('uri', [
                'event-timer/active',
                'event/{event}/timer/start',
                'event/{event}/timer/pause',
                'event/{event}/timer/sync',
                'event/{event}/time-logs',
            ])
            ->delete();
    }
};
