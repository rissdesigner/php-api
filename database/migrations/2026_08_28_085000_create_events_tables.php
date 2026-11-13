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
            // Nullable until the folio backfill; PostgreSQL keeps this position because after() is ignored.
            $table->string('slug', 20)->nullable();
            $table->string('name');
            $table->string('type');
            $table->unsignedBigInteger('event_type_id')->nullable();
            $table->unsignedBigInteger('status_id')->nullable();
            $table->string('direction', 20)->nullable();
            $table->string('outcome', 30)->nullable();
            $table->text('description')->nullable();
            $table->dateTime('start_at');
            $table->dateTime('end_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->string('status')->default('pending')->index();
            $table->text('minutes')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('notes')->nullable();
            $table->string('location')->nullable();
            $table->unsignedBigInteger('sale_id')->nullable();
            $table->unsignedBigInteger('opportunity_id')->nullable();
            $table->foreignId('contact_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('deleted_reason', 500)->nullable();
            $table->unsignedBigInteger('sales_goal_payment_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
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
