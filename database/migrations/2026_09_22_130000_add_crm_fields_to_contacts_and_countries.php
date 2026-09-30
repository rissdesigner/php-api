<?php

use Database\Seeders\CrmCatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('countries', function (Blueprint $table) {
            $table->foreignId('currency_id')->nullable()->after('calling_code')->constrained()->nullOnDelete();
        });

        Schema::table('contacts', function (Blueprint $table) {
            $table->foreignId('currency_id')->nullable()->after('status_id')->constrained()->nullOnDelete();
            $table->foreignId('contact_origin_id')->nullable()->after('currency_id')->constrained()->nullOnDelete();
        });

        Schema::create('contact_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->restrictOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['contact_id', 'tag_id']);
        });

        (new CrmCatalogSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_tags');

        Schema::table('contacts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contact_origin_id');
            $table->dropConstrainedForeignId('currency_id');
        });

        Schema::table('countries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('currency_id');
        });
    }
};
