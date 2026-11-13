<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Column is created with users so the audit columns stay last.
    }

    public function down(): void {}
};
