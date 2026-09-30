<?php

use Database\Seeders\StatusSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('statuses')->where('type', 'crm')->update(['type' => 'opportunity']);

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE statuses MODIFY COLUMN type ENUM('contact', 'opportunity', 'quote', 'invoice', 'payment') NOT NULL DEFAULT 'contact'");
        }

        if (DB::getDriverName() === 'sqlite') {
            Schema::table('statuses', function (Blueprint $table) {
                $table->dropColumn('type');
            });

            Schema::table('statuses', function (Blueprint $table) {
                $table->string('type')->default('contact')->after('color');
            });
        }

        if ($this->hasUniqueIndex('statuses', ['color'])) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->dropUnique(['color']);
            });
        }

        if (! $this->hasUniqueIndex('statuses', ['type', 'color'])) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->unique(['type', 'color']);
            });
        }

        (new StatusSeeder)->run();
    }

    public function down(): void
    {
        $crmStatusIds = DB::table('statuses')
            ->whereIn('type', ['opportunity', 'quote', 'invoice', 'payment'])
            ->pluck('id');

        if ($crmStatusIds->isNotEmpty() && Schema::hasTable('contacts')) {
            $fallbackStatusId = DB::table('statuses')
                ->where('type', 'contact')
                ->orderBy('order')
                ->value('id');

            if ($fallbackStatusId !== null) {
                DB::table('contacts')
                    ->whereIn('status_id', $crmStatusIds)
                    ->update(['status_id' => $fallbackStatusId]);
            }
        }

        DB::table('statuses')
            ->whereIn('type', ['opportunity', 'quote', 'invoice', 'payment'])
            ->delete();

        if ($this->hasUniqueIndex('statuses', ['type', 'color'])) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->dropUnique(['type', 'color']);
            });
        }

        if (! $this->hasUniqueIndex('statuses', ['color'])) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->unique('color');
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE statuses MODIFY COLUMN type ENUM('contact', 'crm') NOT NULL DEFAULT 'contact'");
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasUniqueIndex(string $table, array $columns): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['unique'] ?? false) && ($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
};
