<?php

use Database\Seeders\PermissionCatalogSeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('contact_statuses', 'statuses');

        Schema::table('statuses', function (Blueprint $table) {
            $table->string('color', 7)->nullable()->after('priority');
            // Plain strings: StatusType and StatusLifecycle validate the values, so later migrations can add new ones.
            $table->string('type')->default('contact')->after('color');
            $table->string('status')->default('active')->after('type');
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropForeign(['contact_status_id']);
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->renameColumn('contact_status_id', 'status_id');
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreign('status_id')->references('id')->on('statuses')->restrictOnDelete();
            $table->unsignedTinyInteger('rate')->nullable()->after('status_id');
        });

        (new StatusSeeder)->run();

        Schema::table('statuses', function (Blueprint $table) {
            $table->unique('color');
        });

        if ($this->permissionRoutesUseLegacyUnique()) {
            Schema::table('permission_routes', function (Blueprint $table) {
                $table->dropUnique(['method', 'uri']);
                $table->unique(['permission_id', 'method', 'uri']);
            });
        }

        (new PermissionCatalogSeeder)->run();
    }

    private function permissionRoutesUseLegacyUnique(): bool
    {
        $indexes = Schema::getIndexes('permission_routes');

        foreach ($indexes as $index) {
            if (($index['unique'] ?? false) && ($index['columns'] ?? []) === ['method', 'uri']) {
                return true;
            }
        }

        return false;
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropForeign(['status_id']);
            $table->dropColumn('rate');
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->renameColumn('status_id', 'contact_status_id');
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreign('contact_status_id')->references('id')->on('statuses')->restrictOnDelete();
        });

        Schema::table('statuses', function (Blueprint $table) {
            $table->dropUnique(['color']);
            $table->dropColumn(['color', 'type', 'status']);
        });

        Schema::rename('statuses', 'contact_statuses');
    }
};
