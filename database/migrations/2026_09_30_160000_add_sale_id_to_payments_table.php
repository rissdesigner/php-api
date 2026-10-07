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
            $table->foreignId('sale_id')->nullable()->after('contact_id')->constrained()->nullOnDelete();
        });

        DB::table('payments')
            ->whereNotNull('invoice_id')
            ->update([
                'sale_id' => DB::raw('(select invoices.sale_id from invoices where invoices.id = payments.invoice_id)'),
            ]);
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sale_id');
        });
    }
};
