<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_logs', function (Blueprint $table) {
            $table->foreignId('email_id')->nullable()->after('comment')->constrained('emails')->nullOnDelete();
        });

        Schema::table('sale_logs', function (Blueprint $table) {
            $table->foreignId('email_id')->nullable()->after('comment')->constrained('emails')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contact_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_id');
        });

        Schema::table('sale_logs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('email_id');
        });
    }
};
