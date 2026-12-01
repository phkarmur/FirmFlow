<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services_servicecategory', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->string('name', 150);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unique(['firm_id', 'name']);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('services_service', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('category_id')->constrained('services_servicecategory')->cascadeOnDelete();
            $table->string('name', 150);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->unique(['category_id', 'name']);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('services_tasktype', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('service_id')->constrained('services_service')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('code', 50)->default('');
            $table->json('default_due_rule');
            $table->string('recurrence', 20)->default('none');
            $table->string('default_priority', 10)->default('normal');
            $table->boolean('requires_fy')->default(true);
            $table->boolean('requires_period')->default(true);
            $table->string('period_kind', 10)->default('month');
            $table->boolean('is_billable_default')->default(true);
            $table->boolean('uses_assessment_year')->default(false);
            $table->boolean('allow_out_of_order_milestones')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unique(['service_id', 'name']);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('services_tasktypetodotemplate', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_type_id')->constrained('services_tasktype')->cascadeOnDelete();
            $table->string('text');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_mandatory')->default(false);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('services_milestone', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('task_type_id')->constrained('services_tasktype')->cascadeOnDelete();
            $table->string('name', 150);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_terminal')->default(false);
            $table->json('can_be_completed_by');
            $table->json('auto_resolve_issue_labels');
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('services_pendingissuelabel', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->string('name', 100);
            $table->boolean('is_client_side')->default(false);
            $table->boolean('blocks_completion')->default(true);
            $table->boolean('is_active')->default(true);
            $table->unique(['firm_id', 'name']);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('services_complianceevent', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->string('code', 30);
            $table->string('title', 150);
            $table->string('scope', 150)->default('');
            $table->string('description')->default('');
            $table->unsignedSmallInteger('due_day');
            $table->json('due_months');
            $table->unsignedSmallInteger('warn_days')->default(2);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unique(['firm_id', 'code']);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services_complianceevent');
        Schema::dropIfExists('services_pendingissuelabel');
        Schema::dropIfExists('services_milestone');
        Schema::dropIfExists('services_tasktypetodotemplate');
        Schema::dropIfExists('services_tasktype');
        Schema::dropIfExists('services_service');
        Schema::dropIfExists('services_servicecategory');
    }
};
