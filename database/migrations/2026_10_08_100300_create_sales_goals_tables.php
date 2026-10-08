<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_goals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('period');
            $table->decimal('bonus_amount', 14, 2)->default(0);
            $table->decimal('threshold_percent', 5, 2)->default(50);
            $table->decimal('commission_percent', 5, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'period']);
        });

        Schema::create('sales_goal_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_goal_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 30);
            $table->decimal('target', 14, 2);
            $table->decimal('weight', 5, 2);
            $table->unique(['sales_goal_id', 'metric']);
        });

        Schema::create('sales_goal_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_goal_id')->constrained()->restrictOnDelete();
            $table->date('period');
            $table->decimal('score', 7, 2);
            $table->decimal('threshold_percent', 5, 2);
            $table->boolean('eligible');
            $table->decimal('bonus_base', 14, 2);
            $table->decimal('bonus_amount', 14, 2);
            $table->decimal('commission_percent', 5, 2);
            $table->decimal('commission_amount', 14, 2);
            $table->decimal('total_amount', 14, 2);
            $table->json('metrics');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['user_id', 'period']);
        });

        Schema::create('sales_goal_payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_goal_payment_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 30);
            $table->unsignedBigInteger('item_id');
            $table->decimal('amount', 14, 2)->nullable();
            $table->decimal('commission_amount', 14, 2)->nullable();
            // One record can only be paid once, whatever closing it belongs to.
            $table->unique(['metric', 'item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_goal_payment_items');
        Schema::dropIfExists('sales_goal_payments');
        Schema::dropIfExists('sales_goal_metrics');
        Schema::dropIfExists('sales_goals');
    }
};
