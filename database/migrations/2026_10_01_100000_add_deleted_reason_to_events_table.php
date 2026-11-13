<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Column is created with events, before the audit columns.
    }

    public function down(): void {}
};
