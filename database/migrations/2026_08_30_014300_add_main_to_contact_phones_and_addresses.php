<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contact_phones', function (Blueprint $table) {
            $table->boolean('main')->default(false)->after('type');
        });

        Schema::table('contact_address', function (Blueprint $table) {
            $table->boolean('main')->default(false)->after('address_id');
        });
    }

    public function down(): void
    {
        Schema::table('contact_phones', function (Blueprint $table) {
            $table->dropColumn('main');
        });

        Schema::table('contact_address', function (Blueprint $table) {
            $table->dropColumn('main');
        });
    }
};
