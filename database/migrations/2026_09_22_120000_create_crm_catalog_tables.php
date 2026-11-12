<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 10)->unique();
            $table->string('name', 100);
            $table->decimal('rate', 14, 6);
        });

        Schema::create('contact_origins', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 100);
            $table->string('name_spanish', 100);
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
        });

        Schema::create('lost_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->string('name', 150);
            $table->string('name_spanish', 150);
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 50)->unique();
            $table->string('name', 100);
            $table->string('name_spanish', 100);
            $table->timestamp('created_at')->useCurrent();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('name_spanish');
            $table->enum('type', ['contact', 'opportunity', 'product']);
            $table->timestamp('created_at')->useCurrent();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->unique(['name', 'type']);
        });

        Schema::create('products', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['product', 'service']);
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->foreignId('currency_id')->constrained()->restrictOnDelete();
            $table->decimal('price_unit', 14, 2);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('taxes', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 100)->unique();
            $table->string('name', 100);
            $table->string('name_spanish', 100);
            $table->string('description', 255)->nullable();
            $table->string('type', 30);
            $table->decimal('rate', 8, 4);
            $table->foreignId('country_id')->constrained()->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('product_taxes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tax_id')->constrained()->restrictOnDelete();
            $table->unique(['product_id', 'tax_id']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('product_taxes');
        Schema::dropIfExists('taxes');
        Schema::dropIfExists('products');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('lost_reasons');
        Schema::dropIfExists('contact_origins');
        Schema::dropIfExists('currencies');
    }
};
