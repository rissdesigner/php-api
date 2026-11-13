<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('payments')
            ->whereNotNull('invoice_id')
            ->update([
                'sale_id' => DB::raw('(select invoices.sale_id from invoices where invoices.id = payments.invoice_id)'),
            ]);
    }

    public function down(): void {}
};
