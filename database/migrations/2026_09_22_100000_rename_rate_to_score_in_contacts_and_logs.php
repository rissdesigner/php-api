<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->renameColumn('rate', 'score');
        });

        Schema::table('contact_logs', function (Blueprint $table) {
            $table->renameColumn('rate', 'score');
        });

        Schema::table('user_logs', function (Blueprint $table) {
            $table->renameColumn('rate', 'score');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->renameColumn('score', 'rate');
        });

        Schema::table('contact_logs', function (Blueprint $table) {
            $table->renameColumn('score', 'rate');
        });

        Schema::table('user_logs', function (Blueprint $table) {
            $table->renameColumn('score', 'rate');
        });
    }
};
