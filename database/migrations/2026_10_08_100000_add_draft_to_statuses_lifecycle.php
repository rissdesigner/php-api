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
        Schema::table('statuses', function (Blueprint $table) {
            $table->enum('status', ['draft', 'active', 'completed', 'cancel', 'close'])->default('active')->change();
        });

        (new StatusSeeder)->run();
    }

    public function down(): void
    {
        DB::table('statuses')->where('status', 'draft')->update(['status' => 'active']);

        Schema::table('statuses', function (Blueprint $table) {
            $table->enum('status', ['active', 'completed', 'cancel', 'close'])->default('active')->change();
        });
    }
};
