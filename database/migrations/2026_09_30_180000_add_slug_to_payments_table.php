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
            $table->string('slug', 20)->nullable()->after('id');
        });

        $this->backfillSlugs();

        Schema::table('payments', function (Blueprint $table) {
            $table->string('slug', 20)->nullable(false)->change();
            $table->unique('slug');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });

        DB::table('sequences')->where('type', 'payment')->delete();
    }

    /**
     * Existing payments get folios numbered by creation order within their year,
     * and the sequence continues from the last assigned number.
     */
    private function backfillSlugs(): void
    {
        $lastNumbers = [];

        DB::table('payments')
            ->orderBy('created_at')
            ->orderBy('id')
            ->select(['id', 'created_at'])
            ->each(function (object $payment) use (&$lastNumbers): void {
                $year = (int) date('Y', strtotime((string) $payment->created_at));
                $lastNumbers[$year] = ($lastNumbers[$year] ?? 0) + 1;

                DB::table('payments')->where('id', $payment->id)->update([
                    'slug' => sprintf('PY-%d-%06d', $year, $lastNumbers[$year]),
                ]);
            });

        foreach ($lastNumbers as $year => $lastNumber) {
            DB::table('sequences')->updateOrInsert(
                ['type' => 'payment', 'year' => $year],
                ['last_number' => $lastNumber, 'updated_at' => now()],
            );
        }
    }
};
