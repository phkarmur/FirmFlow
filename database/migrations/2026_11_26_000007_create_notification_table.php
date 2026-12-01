<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications_notification', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('accounts_user')->cascadeOnDelete();
            $table->string('kind', 30)->index();
            $table->foreignUuid('task_id')->nullable()->constrained('tasks_task')->cascadeOnDelete();
            $table->string('title', 255);
            $table->text('body');
            $table->boolean('is_read')->default(false)->index();
            $table->dateTime('read_at', 6)->nullable();
            $table->json('channels_sent');
            $table->string('link', 255)->default('');
            $table->index(['user_id', 'is_read', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications_notification');
    }
};
