<?php

use Database\Seeders\ContactBusinessSeeder;
use Database\Seeders\ContactStatusSeeder;
use Database\Seeders\CountrySeeder;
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
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
        });

        Schema::create('contact_businesses', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->string('name');
            $table->foreignId('country_id')->constrained()->restrictOnDelete();
            $table->enum('type', ['company', 'person']);
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
            $table->unique(['country_id', 'code']);
        });

        (new ContactStatusSeeder)->run();
        (new ContactBusinessSeeder)->run();

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('country_id')->nullable()->after('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_business_id')->nullable()->after('country_id')->constrained()->restrictOnDelete();
            $table->foreignId('contact_status_id')->nullable()->after('contact_business_id')->constrained()->restrictOnDelete();
            $table->string('image_profile')->nullable()->after('contact_status_id');
            $table->text('notes')->nullable()->after('image_profile');
            $table->enum('language', ['Spanish', 'English'])->default('English')->after('notes');
            $table->enum('contact_method', ['email', 'phone', 'meet', 'message', 'chat'])->nullable()->after('language');
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_status_id');
            $table->dropConstrainedForeignId('contact_business_id');
            $table->dropConstrainedForeignId('country_id');
            $table->dropColumn(['image_profile', 'notes', 'language', 'contact_method']);
        });

        Schema::dropIfExists('contact_businesses');
        Schema::dropIfExists('contact_statuses');
    }
};
