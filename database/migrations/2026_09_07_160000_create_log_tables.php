<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('contact_logs')->nullOnDelete();
            $table->string('name', 300);
            $table->enum('type', ['private', 'public']);
            $table->enum('priority', ['high', 'medium', 'low']);
            $table->unsignedTinyInteger('rate')->nullable();
            $table->text('description')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['contact_id', 'type']);
            $table->index('parent_id');
        });

        Schema::create('user_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_id')->nullable()->constrained('user_logs')->nullOnDelete();
            $table->string('name', 300);
            $table->enum('type', ['private', 'public']);
            $table->enum('priority', ['high', 'medium', 'low']);
            $table->unsignedTinyInteger('rate')->nullable();
            $table->text('description')->nullable();
            $table->text('comment')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['user_id', 'type']);
            $table->index('parent_id');
        });

        Schema::create('contact_log_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_log_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->timestamps();
            $table->softDeletes();
            $table->index('contact_log_id');
        });

        Schema::create('user_log_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_log_id')->constrained()->cascadeOnDelete();
            $table->string('path');
            $table->string('original_name');
            $table->timestamps();
            $table->softDeletes();
            $table->index('user_log_id');
        });

        Schema::create('contact_log_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_log_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('reaction', ['like', 'dislike']);
            $table->timestamps();
            $table->unique(['contact_log_id', 'user_id']);
        });

        Schema::create('user_log_reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_log_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->enum('reaction', ['like', 'dislike']);
            $table->timestamps();
            $table->unique(['user_log_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_log_reactions');
        Schema::dropIfExists('contact_log_reactions');
        Schema::dropIfExists('user_log_attachments');
        Schema::dropIfExists('contact_log_attachments');
        Schema::dropIfExists('user_logs');
        Schema::dropIfExists('contact_logs');
    }
};
