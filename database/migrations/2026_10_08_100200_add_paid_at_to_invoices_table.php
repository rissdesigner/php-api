<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('paid_at')->nullable()->after('due_date')->index();
        });

        $paidStatusIds = DB::table('statuses')->where('type', 'invoice')->where('status', 'completed')->pluck('id');

        DB::table('invoices')->whereIn('status_id', $paidStatusIds)->update([
            'paid_at' => DB::raw("COALESCE(
                (SELECT MAX(payments.payment_date) FROM payments
                    INNER JOIN statuses ON statuses.id = payments.status_id
                    WHERE payments.invoice_id = invoices.id AND statuses.code = 'PAY_APPLIED' AND payments.deleted_at IS NULL),
                invoices.updated_at
            )"),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['paid_at']);
            $table->dropColumn('paid_at');
        });
    }
};
