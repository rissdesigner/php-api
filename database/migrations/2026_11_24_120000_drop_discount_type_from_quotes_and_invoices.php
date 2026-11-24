<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->dropColumn('discount_type');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('discount_type');
        });
    }

    public function down(): void
    {
        Schema::table('quotes', function (Blueprint $table) {
            $table->enum('discount_type', ['percentage', 'fixed'])->default('fixed');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->enum('discount_type', ['percentage', 'fixed'])->default('fixed');
        });
    }
};
