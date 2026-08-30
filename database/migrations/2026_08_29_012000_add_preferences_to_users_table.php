<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('light_mode')->default(true)->after('address_id');
            $table->text('notes')->nullable()->after('light_mode');
            $table->enum('language', ['Spanish', 'English'])->default('English')->after('notes');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['light_mode', 'notes', 'language']);
        });
    }
};
