<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Columns are created with users so updated_by and the timestamps stay last.
    }

    public function down(): void {}
};
