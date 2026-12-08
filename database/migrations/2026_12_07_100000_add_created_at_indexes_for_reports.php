<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// The opportunity follow-up report finds the opportunities with activity in a period by these created_at.
return new class extends Migration
{
    private const TABLES = ['opportunities', 'quotes', 'invoices', 'payments', 'events'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->index('created_at'));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropIndex(['created_at']));
        }
    }
};
