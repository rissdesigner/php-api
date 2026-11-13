<?php

use Database\Seeders\ContactBusinessSeeder;
use Database\Seeders\CountrySeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        (new CountrySeeder)->run();

        Schema::create('contact_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('name_spanish');
            $table->unsignedInteger('order');
            $table->unsignedInteger('priority');
            $table->string('color', 7)->nullable();
            $table->string('type')->default('contact');
            $table->string('status')->default('active');
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
        });

        Schema::create('contact_businesses', function (Blueprint $table) {
            $table->id();
            $table->string('slug');
            $table->string('name');
            $table->foreignId('country_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['company', 'person']);
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
            $table->unique(['country_id', 'slug']);
        });

        (new StatusSeeder)->run();
        (new ContactBusinessSeeder)->run();

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreign('contact_business_id')->references('id')->on('contact_businesses')->restrictOnDelete();
            $table->foreign('contact_status_id')->references('id')->on('contact_statuses')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropForeign(['contact_status_id']);
            $table->dropForeign(['contact_business_id']);
        });

        Schema::dropIfExists('contact_businesses');
        Schema::dropIfExists('contact_statuses');
    }
};
