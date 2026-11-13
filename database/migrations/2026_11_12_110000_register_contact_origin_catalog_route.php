<?php

use App\Models\PermissionRoute;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;

/**
 * The contact create and edit forms pick a contact origin, so their permissions read the origins catalog.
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
            ->where('uri', 'catalogs/contact-origins')
            ->whereHas('permission', fn (Builder $query) => $query->whereIn('slug', [
                'POST_CONTACT',
                'PUT_CONTACT_ID',
            ]))
            ->delete();
    }
};
