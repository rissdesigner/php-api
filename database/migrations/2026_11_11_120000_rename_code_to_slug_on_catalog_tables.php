<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('countries', 'code')) {
            return;
        }

        Schema::table('countries', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->renameColumn('code', 'slug');
        });

        Schema::table('countries', function (Blueprint $table) {
            $table->unique('slug');
        });

        Schema::table('states', function (Blueprint $table) {
            $table->dropUnique(['country_id', 'code']);
            $table->renameColumn('code', 'slug');
        });

        Schema::table('states', function (Blueprint $table) {
            $table->unique(['country_id', 'slug']);
        });

        Schema::table('contact_businesses', function (Blueprint $table) {
            $table->dropUnique(['country_id', 'code']);
            $table->renameColumn('code', 'slug');
        });

        Schema::table('contact_businesses', function (Blueprint $table) {
            $table->unique(['country_id', 'slug']);
        });

        Schema::table('lost_reasons', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->renameColumn('code', 'slug');
        });

        Schema::table('lost_reasons', function (Blueprint $table) {
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('countries', 'slug')) {
            return;
        }

        Schema::table('countries', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->renameColumn('slug', 'code');
        });

        Schema::table('countries', function (Blueprint $table) {
            $table->unique('code');
        });

        Schema::table('states', function (Blueprint $table) {
            $table->dropUnique(['country_id', 'slug']);
            $table->renameColumn('slug', 'code');
        });

        Schema::table('states', function (Blueprint $table) {
            $table->unique(['country_id', 'code']);
        });

        Schema::table('contact_businesses', function (Blueprint $table) {
            $table->dropUnique(['country_id', 'slug']);
            $table->renameColumn('slug', 'code');
        });

        Schema::table('contact_businesses', function (Blueprint $table) {
            $table->unique(['country_id', 'code']);
        });

        Schema::table('lost_reasons', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->renameColumn('slug', 'code');
        });

        Schema::table('lost_reasons', function (Blueprint $table) {
            $table->unique('code');
        });
    }
};
