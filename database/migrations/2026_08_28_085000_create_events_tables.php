<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('type');
            $table->text('description')->nullable();
            $table->dateTime('start_at');
            $table->dateTime('end_at')->nullable();
            $table->string('status')->default('pending')->index();
            $table->text('minutes')->nullable();
            $table->text('notes')->nullable();
            $table->string('location')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('start_at');
        });

        Schema::create('contact_event', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->boolean('confirmed')->default(false);
            $table->boolean('attended')->default(false);
            $table->softDeletes();
            $table->unique(['event_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_event');
        Schema::dropIfExists('events');
    }
};
