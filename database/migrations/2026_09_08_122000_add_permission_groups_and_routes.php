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
            $table->foreignId('parent_id')->nullable()->constrained('permission_groups')->nullOnDelete();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('name_es');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('permissions', function (Blueprint $table) {
            $table->foreignId('permission_group_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->string('name_es')->default('')->after('name');
            $table->text('description_es')->nullable()->after('description');
            $table->unsignedInteger('sort_order')->default(0)->after('description_es');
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
            $table->dropConstrainedForeignId('permission_group_id');
            $table->dropColumn(['name_es', 'description_es', 'sort_order']);
        });

        Schema::dropIfExists('permission_groups');
    }
};
