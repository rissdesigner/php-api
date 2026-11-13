<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            // Nullable until the folio backfill; PostgreSQL keeps this position because after() is ignored.
            $table->string('slug', 20)->nullable();
            $table->string('name');
            $table->enum('type', ['company', 'person']);
            $table->string('email')->nullable()->index();
            $table->string('job_title')->nullable();
            $table->string('tax_id')->nullable()->unique();
            $table->text('description')->nullable();
            $table->timestamp('client_at')->nullable()->index();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('country_id')->nullable()->constrained()->restrictOnDelete();
            $table->unsignedBigInteger('contact_business_id')->nullable();
            $table->unsignedBigInteger('contact_status_id')->nullable();
            $table->unsignedTinyInteger('rate')->nullable();
            $table->string('image_profile')->nullable();
            $table->text('notes')->nullable();
            $table->enum('language', ['Spanish', 'English'])->default('English');
            $table->enum('contact_method', ['email', 'phone', 'meet', 'message', 'chat'])->nullable();
            $table->unsignedBigInteger('currency_id')->nullable();
            $table->unsignedBigInteger('contact_origin_id')->nullable();
            $table->string('deleted_reason', 500)->nullable();
            $table->unsignedBigInteger('sales_goal_payment_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('type');
        });

        Schema::create('contact_phones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->constrained()->restrictOnDelete();
            $table->string('phone', 30);
            $table->enum('type', ['personal', 'business']);
            $table->boolean('main')->default(false);
            $table->string('description')->nullable();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['contact_id', 'type']);
        });

        Schema::create('contact_address', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('address_id')->constrained()->cascadeOnDelete();
            $table->boolean('main')->default(false);
            $table->softDeletes();
            $table->unique(['contact_id', 'address_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_address');
        Schema::dropIfExists('contact_phones');
        Schema::dropIfExists('contacts');
    }
};
