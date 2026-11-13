<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('tax_id', 20)->nullable()->unique();
            $table->foreignId('contact_business_id')->nullable()->index()->constrained()->restrictOnDelete();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('contact_name')->nullable();
            $table->string('image')->nullable();
            $table->string('bank_name', 100)->nullable();
            $table->string('bank_account', 30)->nullable();
            $table->string('bank_clabe', 18)->nullable();
            $table->foreignId('address_id')->nullable()->index()->constrained()->nullOnDelete();
            $table->text('description')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        // Fresh databases already get users.company_id from the create users migration, next to address_id.
        if (! Schema::hasColumn('users', 'company_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->unsignedBigInteger('company_id')->nullable();
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->index('company_id');
            $table->foreign('company_id')->references('id')->on('companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropIndex(['company_id']);
        });

        Schema::dropIfExists('companies');
    }
};
