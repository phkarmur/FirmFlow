<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bulk_bulkbatch', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained('accounts_branch')->cascadeOnDelete();
            $table->string('name', 150);
            $table->foreignUuid('task_type_id')->constrained('services_tasktype')->cascadeOnDelete();
            $table->string('client_selection', 255)->default('all');
            $table->foreignUuid('default_assigned_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->foreignUuid('default_leader_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->foreignUuid('default_manager_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->json('schedule');
            $table->boolean('is_active')->default(true);
            $table->foreignUuid('created_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
        });

        Schema::create('bulk_bulkbatchrun', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('batch_id')->constrained('bulk_bulkbatch')->cascadeOnDelete();
            $table->foreignUuid('fy_id')->constrained('periods_financialyear')->cascadeOnDelete();
            $table->foreignUuid('period_id')->constrained('periods_period')->cascadeOnDelete();
            $table->dateTime('run_at', 6);
            $table->foreignUuid('run_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->string('status', 15)->default('preview');
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('error_count')->default(0);
        });

        Schema::create('bulk_bulkbatchrunitem', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('run_id')->constrained('bulk_bulkbatchrun')->cascadeOnDelete();
            $table->foreignUuid('client_id')->constrained('clients_client')->cascadeOnDelete();
            $table->foreignUuid('task_id')->nullable()->constrained('tasks_task')->nullOnDelete();
            $table->string('outcome', 20);
            $table->string('message', 255)->default('');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bulk_bulkbatchrunitem');
        Schema::dropIfExists('bulk_bulkbatchrun');
        Schema::dropIfExists('bulk_bulkbatch');
    }
};
