<?php

use Database\Seeders\StatusSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        (new StatusSeeder)->run();
    }

    public function down(): void
    {
        DB::table('statuses')->where('status', 'freeze')->update(['status' => 'active']);
    }
};
