<?php

use App\Models\PermissionRoute;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;

/**
 * State, tax and contact business forms pick a country, so their permissions read the countries catalog.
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
            ->where('uri', 'catalogs/countries')
            ->whereHas('permission', fn (Builder $query) => $query->whereIn('slug', [
                'MANAGE_STATES',
                'MANAGE_TAXES',
                'MANAGE_CONTACT_BUSINESSES',
            ]))
            ->delete();
    }
};
