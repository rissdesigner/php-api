<?php

use App\Models\PermissionRoute;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;

/**
 * The customer detail lists contacts to link as related contacts, so GET_CUSTOMERS reads the contacts list.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        PermissionRoute::query()
            ->where('method', 'GET')
            ->where('uri', 'contacts')
            ->whereHas('permission', fn (Builder $query) => $query->where('slug', 'GET_CUSTOMERS'))
            ->delete();
    }
};
