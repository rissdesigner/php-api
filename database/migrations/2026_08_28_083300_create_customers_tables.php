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
            $table->string('name');
            $table->enum('type', ['company', 'person']);
            $table->string('email')->nullable()->index();
            $table->string('job_title')->nullable();
            $table->string('tax_id')->nullable()->unique();
            $table->text('description')->nullable();
            $table->timestamp('client_at')->nullable()->index();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('contacts')->nullOnDelete();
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
