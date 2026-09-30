<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('opportunities', 'notes')) {
            Schema::table('opportunities', function (Blueprint $table) {
                $table->text('notes')->nullable()->after('description');
            });
        }

        if (! $this->hasIndex('statuses', ['type'], unique: false)) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->index('type');
            });
        }

        if (! $this->hasIndex('statuses', ['type', 'status'], unique: false)) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->index(['type', 'status']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('opportunities', 'notes')) {
            Schema::table('opportunities', function (Blueprint $table) {
                $table->dropColumn('notes');
            });
        }

        if ($this->hasIndex('statuses', ['type'], unique: false)) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->dropIndex(['type']);
            });
        }

        if ($this->hasIndex('statuses', ['type', 'status'], unique: false)) {
            Schema::table('statuses', function (Blueprint $table) {
                $table->dropIndex(['type', 'status']);
            });
        }
    }

    /**
     * @param  list<string>  $columns
     */
    private function hasIndex(string $table, array $columns, bool $unique): bool
    {
        foreach (Schema::getIndexes($table) as $index) {
            if (($index['unique'] ?? false) === $unique && ($index['columns'] ?? []) === $columns) {
                return true;
            }
        }

        return false;
    }
};
