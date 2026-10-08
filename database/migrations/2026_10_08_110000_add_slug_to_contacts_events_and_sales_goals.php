<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Table => [sequence type, folio prefix]. Kept here so the migration does not depend on SequenceType changing later.
     */
    private const TABLES = [
        'contacts' => ['contact', 'CT'],
        'events' => ['event', 'EV'],
        'sales_goals' => ['sales_goal', 'SG'],
        'sales_goal_payments' => ['sales_goal_payment', 'SGP'],
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table => [$type, $prefix]) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('slug', 20)->nullable()->after('id');
            });

            $this->backfillSlugs($table, $type, $prefix);

            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->string('slug', 20)->nullable(false)->change();
                $blueprint->unique('slug');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table => [$type]) {
            Schema::table($table, function (Blueprint $blueprint) {
                $blueprint->dropUnique(['slug']);
                $blueprint->dropColumn('slug');
            });

            DB::table('sequences')->where('type', $type)->delete();
        }
    }

    /**
     * Existing records get folios numbered by creation order within their year,
     * and the sequence continues from the last assigned number.
     */
    private function backfillSlugs(string $table, string $type, string $prefix): void
    {
        $lastNumbers = [];

        DB::table($table)
            ->orderBy('created_at')
            ->orderBy('id')
            ->select(['id', 'created_at'])
            ->each(function (object $record) use ($table, $prefix, &$lastNumbers): void {
                $year = (int) date('Y', strtotime((string) ($record->created_at ?? now())));
                $lastNumbers[$year] = ($lastNumbers[$year] ?? 0) + 1;

                DB::table($table)->where('id', $record->id)->update([
                    'slug' => sprintf('%s-%d-%06d', $prefix, $year, $lastNumbers[$year]),
                ]);
            });

        foreach ($lastNumbers as $year => $lastNumber) {
            DB::table('sequences')->updateOrInsert(
                ['type' => $type, 'year' => $year],
                ['last_number' => $lastNumber, 'updated_at' => now()],
            );
        }
    }
};
