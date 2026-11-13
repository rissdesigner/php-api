<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('events', 'duration_minutes')) {
            return;
        }

        if (! Schema::hasColumn('events', 'duration_seconds')) {
            Schema::table('events', function (Blueprint $table) {
                $table->unsignedInteger('duration_seconds')->nullable();
            });
        }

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
            // smallint on PostgreSQL has no unsigned range, so the cap is 32767.
            'duration_minutes' => DB::raw('LEAST(ROUND(duration_seconds / 60.0), 32767)'),
        ]);

        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('duration_seconds');
        });
    }
};
