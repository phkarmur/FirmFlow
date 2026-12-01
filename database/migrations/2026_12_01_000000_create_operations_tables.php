<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('operations_groups', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 150)->unique();
            $table->json('permissions');
            $table->timestamps();
        });

        Schema::create('operations_group_members', function (Blueprint $table): void {
            $table->foreignUuid('group_id')->constrained('operations_groups')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('accounts_user')->cascadeOnDelete();
            $table->primary(['group_id', 'user_id']);
        });

        Schema::create('operations_job_schedules', function (Blueprint $table): void {
            $table->string('job', 60)->primary();
            $table->boolean('is_enabled');
            $table->string('type', 12);
            $table->string('timezone', 64);
            $table->json('settings');
            $table->dateTime('last_dispatched_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('operations_job_schedules');
        Schema::dropIfExists('operations_group_members');
        Schema::dropIfExists('operations_groups');
    }
};
