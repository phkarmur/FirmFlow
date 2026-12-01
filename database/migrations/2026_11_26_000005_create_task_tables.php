<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tasks_tasksequence', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->integer('year');
            $table->unsignedInteger('last_number')->default(0);
            $table->unique(['firm_id', 'year']);
        });

        Schema::create('tasks_task', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained('accounts_branch')->cascadeOnDelete();
            $table->string('task_number', 50)->unique();
            $table->foreignUuid('client_id')->constrained('clients_client')->restrictOnDelete();
            $table->foreignUuid('task_type_id')->constrained('services_tasktype')->restrictOnDelete();
            $table->string('task_type_name_snapshot', 150);
            $table->foreignUuid('fy_id')->nullable()->constrained('periods_financialyear')->restrictOnDelete();
            $table->foreignUuid('period_id')->nullable()->constrained('periods_period')->restrictOnDelete();
            $table->string('title', 255)->index();
            $table->text('description');
            $table->string('status', 20)->default('not_started')->index();
            $table->string('priority', 10)->default('normal')->index();
            $table->date('due_date')->index();
            $table->string('due_date_source', 20)->default('rule');
            $table->date('start_date')->nullable();
            $table->dateTime('completed_at', 6)->nullable();
            $table->foreignUuid('completed_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->foreignUuid('assigned_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->foreignUuid('leader_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->foreignUuid('manager_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->string('billing_state', 20)->default('unbilled');
            $table->text('on_hold_reason');
            $table->foreignUuid('created_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('deleted_at', 6)->nullable();
            $table->foreignUuid('deleted_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->text('delete_reason');
            $table->string('source', 20)->default('manual');
            $table->uuid('bulk_batch_run_id')->nullable();
            $table->json('custom_fields');
            $table->unsignedInteger('version')->default(1);
            $table->index(['firm_id', 'status', 'due_date']);
            $table->index(['firm_id', 'assigned_user_id', 'status']);
            $table->index(['firm_id', 'client_id', 'status']);
            $table->uuid('active_period_id')->nullable()->virtualAs("case when status <> 'deleted' then period_id else null end");
            $table->unique(['client_id', 'task_type_id', 'fy_id', 'active_period_id'], 'unique_client_task_period');
        });

        Schema::create('tasks_taskmember', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('accounts_user')->cascadeOnDelete();
            $table->foreignUuid('added_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('removed_at', 6)->nullable();
            $table->unique(['task_id', 'user_id']);
        });

        Schema::create('tasks_taskmilestoneprogress', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->foreignUuid('milestone_id')->constrained('services_milestone')->restrictOnDelete();
            $table->string('status', 10)->default('pending');
            $table->foreignUuid('done_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('done_at', 6)->nullable();
            $table->text('note');
            $table->unique(['task_id', 'milestone_id']);
        });

        Schema::create('tasks_tasktodo', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->string('text', 255);
            $table->boolean('is_done')->default(false);
            $table->foreignUuid('done_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('done_at', 6)->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_mandatory')->default(false);
            $table->string('source', 10)->default('template');
        });

        Schema::create('tasks_taskissue', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->foreignUuid('label_id')->constrained('services_pendingissuelabel')->restrictOnDelete();
            $table->text('detail');
            $table->foreignUuid('raised_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('raised_at', 6);
            $table->date('due_date')->nullable();
            $table->string('status', 10)->default('open')->index();
            $table->foreignUuid('resolved_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('resolved_at', 6)->nullable();
            $table->text('resolution_note');
        });

        Schema::create('tasks_taskcomment', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->foreignUuid('user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->text('body');
            $table->json('mentions');
            $table->dateTime('edited_at', 6)->nullable();
            $table->boolean('is_internal')->default(true);
        });

        Schema::create('tasks_taskattachment', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->foreignUuid('uploaded_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->string('file_name', 255);
            $table->string('file', 255);
            $table->string('mime', 100);
            $table->bigInteger('size_bytes');
            $table->string('storage_key', 255);
            $table->string('sha256', 64);
            $table->boolean('is_client_visible')->default(false);
            $table->dateTime('deleted_at', 6)->nullable();
        });

        Schema::create('tasks_tasktimelog', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained('accounts_user')->cascadeOnDelete();
            $table->date('work_date')->index();
            $table->unsignedInteger('minutes');
            $table->boolean('is_billable')->default(true);
            $table->text('note');
        });

        Schema::create('tasks_taskassignmentlog', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->string('field', 20);
            $table->foreignUuid('old_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->foreignUuid('new_user_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->foreignUuid('changed_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('changed_at', 6);
            $table->text('reason');
            $table->string('trigger', 15)->default('manual');
        });

        Schema::create('tasks_taskstatuslog', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('task_id')->constrained('tasks_task')->cascadeOnDelete();
            $table->string('old_status', 20);
            $table->string('new_status', 20);
            $table->foreignUuid('changed_by_id')->nullable()->constrained('accounts_user')->nullOnDelete();
            $table->dateTime('changed_at', 6);
            $table->text('reason');
        });

        Schema::create('tasks_personaltodo', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('user_id')->constrained('accounts_user')->cascadeOnDelete();
            $table->string('text', 255);
            $table->boolean('is_done')->default(false);
            $table->date('due_date')->nullable();
        });

        Schema::create('tasks_stickynote', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->foreignUuid('user_id')->constrained('accounts_user')->cascadeOnDelete();
            $table->string('title', 100)->default('');
            $table->text('content');
            $table->string('color', 20)->default('yellow');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tasks_stickynote');
        Schema::dropIfExists('tasks_personaltodo');
        Schema::dropIfExists('tasks_taskstatuslog');
        Schema::dropIfExists('tasks_taskassignmentlog');
        Schema::dropIfExists('tasks_tasktimelog');
        Schema::dropIfExists('tasks_taskattachment');
        Schema::dropIfExists('tasks_taskcomment');
        Schema::dropIfExists('tasks_taskissue');
        Schema::dropIfExists('tasks_tasktodo');
        Schema::dropIfExists('tasks_taskmilestoneprogress');
        Schema::dropIfExists('tasks_taskmember');
        Schema::dropIfExists('tasks_task');
        Schema::dropIfExists('tasks_tasksequence');
    }
};
