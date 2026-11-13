<?php

use Database\Seeders\PermissionCatalogSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('permission_groups', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->foreignId('parent_id')->nullable()->constrained('permission_groups')->nullOnDelete();
            $table->string('name');
            $table->string('name_es');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->foreign('permission_group_id')->references('id')->on('permission_groups')->nullOnDelete();
        });

        Schema::create('permission_routes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('permission_id')->constrained()->cascadeOnDelete();
            $table->string('method', 10);
            $table->string('uri');
            $table->boolean('skip_if_self')->default(false);
            $table->timestamps();
            $table->unique(['permission_id', 'method', 'uri']);
        });

        (new PermissionCatalogSeeder)->run();
    }

    public function down(): void
    {
        Schema::dropIfExists('permission_routes');

        Schema::table('permissions', function (Blueprint $table) {
            $table->dropForeign(['permission_group_id']);
        });

        Schema::dropIfExists('permission_groups');
    }
};
