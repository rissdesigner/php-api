<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The Spanish name of taxes and lost reasons is optional; readers fall back to `name` when it is missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('taxes', function (Blueprint $table) {
            $table->string('name_spanish', 100)->nullable()->change();
        });

        Schema::table('lost_reasons', function (Blueprint $table) {
            $table->string('name_spanish', 150)->nullable()->change();
        });
    }

    public function down(): void
    {
        DB::table('taxes')->whereNull('name_spanish')->update(['name_spanish' => DB::raw('name')]);
        DB::table('lost_reasons')->whereNull('name_spanish')->update(['name_spanish' => DB::raw('name')]);

        Schema::table('taxes', function (Blueprint $table) {
            $table->string('name_spanish', 100)->nullable(false)->change();
        });

        Schema::table('lost_reasons', function (Blueprint $table) {
            $table->string('name_spanish', 150)->nullable(false)->change();
        });
    }
};
