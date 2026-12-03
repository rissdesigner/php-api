<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emails', function (Blueprint $table) {
            $table->id();
            // VisibleToOwner matches user_id or created_by. The sender is both.
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            // The email this one was resent or cloned from.
            $table->foreignId('parent_id')->nullable()->constrained('emails')->nullOnDelete();
            $table->string('subject');
            $table->text('body');
            $table->text('to');
            $table->text('bcc')->nullable();
            $table->nullableMorphs('documentable');
            $table->enum('status', ['pending', 'sent', 'failed', 'resend'])->default('pending');
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('parent_id');
            $table->index('status');
            $table->index('sent_at');
        });

        Schema::create('email_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_id')->constrained()->cascadeOnDelete();
            $table->string('path', 500);
            $table->string('original_name');
            $table->string('mime', 127);
            $table->unsignedInteger('size');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_attachments');
        Schema::dropIfExists('emails');
    }
};
