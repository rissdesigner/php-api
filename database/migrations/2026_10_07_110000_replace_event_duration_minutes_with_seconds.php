<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedInteger('duration_seconds')->nullable()->after('start_at');
        });

        DB::table('events')->whereNotNull('duration_minutes')->update([
            'duration_seconds' => DB::raw('duration_minutes * 60'),
        ]);

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('duration_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('start_at');
        });

        DB::table('events')->whereNotNull('duration_seconds')->update([
            'duration_minutes' => DB::raw('CASE WHEN duration_seconds > 3932100 THEN 65535 ELSE ROUND(duration_seconds / 60) END'),
        ]);

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('duration_seconds');
        });
    }
};
