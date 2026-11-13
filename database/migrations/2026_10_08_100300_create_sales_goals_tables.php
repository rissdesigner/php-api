<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Records a closing applies, marked with the closing so they are never counted again.
     */
    private const APPLIED_TABLES = ['contacts', 'events', 'opportunities', 'quotes', 'invoices'];

    public function up(): void
    {
        Schema::create('sales_goals', function (Blueprint $table) {
            $table->id();
            // Nullable until the folio backfill; PostgreSQL keeps this position because after() is ignored.
            $table->string('slug', 20)->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->date('period');
            $table->date('effective_to')->nullable();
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
            $table->string('slug', 20)->unique();
            // Not unique: a deleted closing keeps its period and the period can be closed again.
            $table->date('period')->index();
            $table->unsignedInteger('users_count');
            $table->decimal('bonus_amount', 14, 2);
            $table->decimal('commission_amount', 14, 2);
            $table->decimal('total_amount', 14, 2);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
        });

        Schema::create('sales_goal_payment_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_goal_payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_goal_id')->constrained()->restrictOnDelete();
            $table->decimal('score', 7, 2);
            $table->decimal('threshold_percent', 5, 2);
            $table->decimal('bonus_base', 14, 2);
            $table->decimal('bonus_amount', 14, 2);
            $table->decimal('commission_percent', 5, 2);
            $table->decimal('commission_amount', 14, 2);
            $table->decimal('total_amount', 14, 2);
            $table->decimal('commission_base', 14, 2);
            $table->decimal('invoiced_amount', 14, 2);
            $table->decimal('paid_amount', 14, 2);
            $table->unique(['sales_goal_payment_id', 'user_id']);
        });

        Schema::create('sales_goal_payment_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_goal_payment_user_id')->constrained()->cascadeOnDelete();
            $table->string('metric', 30);
            $table->decimal('target', 14, 2)->nullable();
            $table->decimal('weight', 5, 2)->nullable();
            $table->unsignedInteger('records');
            $table->decimal('actual', 14, 2);
            $table->decimal('progress', 9, 2)->nullable();
            $table->decimal('capped_progress', 9, 2)->nullable();
            $table->decimal('contribution', 9, 2)->nullable();
            // The generated name exceeds the 64 characters MySQL allows.
            $table->unique(['sales_goal_payment_user_id', 'metric'], 'sales_goal_payment_metrics_user_metric_unique');
        });

        foreach (self::APPLIED_TABLES as $applied) {
            Schema::table($applied, function (Blueprint $table) {
                $table->foreign('sales_goal_payment_id')->references('id')->on('sales_goal_payments')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::APPLIED_TABLES as $applied) {
            Schema::table($applied, function (Blueprint $table) {
                $table->dropForeign(['sales_goal_payment_id']);
            });
        }

        Schema::dropIfExists('sales_goal_payment_metrics');
        Schema::dropIfExists('sales_goal_payment_users');
        Schema::dropIfExists('sales_goal_payments');
        Schema::dropIfExists('sales_goal_metrics');
        Schema::dropIfExists('sales_goals');
    }
};
