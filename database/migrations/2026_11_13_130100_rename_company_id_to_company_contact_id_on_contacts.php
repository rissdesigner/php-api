<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * contacts.company_id points to another contact, not to the companies table. Fresh databases already create
 * company_contact_id; existing ones rename it and rebuild the index and foreign key so their names match.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rename('company_id', 'company_contact_id');
    }

    public function down(): void
    {
        $this->rename('company_contact_id', 'company_id');
    }

    private function rename(string $from, string $to): void
    {
        if (! Schema::hasColumn('contacts', $from)) {
            return;
        }

        Schema::table('contacts', function (Blueprint $table) use ($from, $to) {
            $table->dropForeign([$from]);
            $table->dropIndex([$from]);
            $table->renameColumn($from, $to);
        });

        Schema::table('contacts', function (Blueprint $table) use ($to) {
            $table->index($to);
            $table->foreign($to)->references('id')->on('contacts')->nullOnDelete();
        });
    }
};
