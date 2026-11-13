<?php

use App\Models\PermissionRoute;
use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Migrations\Migration;

/**
 * Every contact and customer page loads the contact statuses, and the customers list also loads the
 * contact businesses, so the permissions that open those pages read both catalogs.
 */
return new class extends Migration
{
    public function up(): void
    {
        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        $this->detach('statuses/{statusType}', ['GET_CUSTOMERS', 'GET_CONTACT_ID', 'POST_CONTACT', 'PUT_CONTACT_ID']);
        $this->detach('catalogs/contact-businesses', ['GET_CUSTOMERS']);
    }

    /**
     * @param  list<string>  $slugs
     */
    private function detach(string $uri, array $slugs): void
    {
        PermissionRoute::query()
            ->where('method', 'GET')
            ->where('uri', $uri)
            ->whereHas('permission', fn (Builder $query) => $query->whereIn('slug', $slugs))
            ->delete();
    }
};
