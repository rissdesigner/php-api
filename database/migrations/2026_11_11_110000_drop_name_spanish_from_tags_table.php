<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tags are free text typed by users and are never translated, so they keep a single name.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->dropColumn('name_spanish');
        });
    }

    public function down(): void
    {
        Schema::table('tags', function (Blueprint $table) {
            $table->string('name_spanish')->nullable();
        });

        DB::table('tags')->update(['name_spanish' => DB::raw('name')]);

        Schema::table('tags', function (Blueprint $table) {
            $table->string('name_spanish')->nullable(false)->change();
        });
    }
};
