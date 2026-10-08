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
                'sales-goals/summary',
                'sales-goal-metrics',
                'sales-goals',
                'sales-goal',
                'sales-goal/close',
                'sales-goal/{salesGoal}',
                'sales-goal-payments',
                'sales-goal-payment/{salesGoalPayment}',
            ])
            ->delete();
    }
};
