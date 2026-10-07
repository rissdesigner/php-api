<?php

use Database\Seeders\EventTypeSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('name_spanish', 100);
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
        });

        (new EventTypeSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('event_types');
    }
};
