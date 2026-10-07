<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable()->after('invoice_id')->constrained()->restrictOnDelete();
        });

        // Existing payments take the contact of their invoice before the column becomes required.
        DB::table('payments')
            ->whereNull('contact_id')
            ->update([
                'contact_id' => DB::raw('(select invoices.contact_id from invoices where invoices.id = payments.invoice_id)'),
            ]);

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('contact_id')->nullable(false)->change();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_id');
        });
    }
};
