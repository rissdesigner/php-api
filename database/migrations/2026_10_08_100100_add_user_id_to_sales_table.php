<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The deal owner is the opportunity seller; sales opened straight from a quote or invoice fall back to the contact owner.
        DB::table('sales')->update([
            'user_id' => DB::raw('COALESCE(
                (SELECT opportunities.user_id FROM opportunities WHERE opportunities.sale_id = sales.id ORDER BY opportunities.id LIMIT 1),
                (SELECT contacts.user_id FROM contacts WHERE contacts.id = sales.contact_id)
            )'),
        ]);
    }

    public function down(): void {}
};
