<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients_clientgroup', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->string('name', 150);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->unique(['firm_id', 'name']);
        });
        Schema::create('clients_client', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->foreignUuid('client_group_id')->nullable()->constrained('clients_clientgroup')->nullOnDelete();
            $table->string('name')->index();
            $table->string('client_type', 20)->default('individual');
            $table->text('pan_encrypted');
            $table->string('pan_masked', 12)->default('')->index();
            $table->string('pan_hash', 64)->default('')->index();
            $table->string('gstin', 15)->default('')->index();
            $table->string('tan', 10)->default('');
            $table->string('cin', 21)->default('');
            $table->string('email', 254)->default('');
            $table->string('phone', 25)->default('');
            $table->text('address');
            $table->string('state_code', 2)->default('');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_blocked_for_new_tasks')->default(false);
            $table->text('notes');
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->index(['firm_id', 'name']);
            $table->index(['firm_id', 'pan_masked']);
            $table->index(['firm_id', 'gstin']);
        });
        Schema::create('clients_clientcontact', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('client_id')->constrained('clients_client')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('role', 20)->default('owner');
            $table->string('email', 254)->default('');
            $table->string('phone', 25)->default('');
            $table->boolean('is_primary')->default(false);
            $table->boolean('receives_task_emails')->default(true);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clients_clientcontact');
        Schema::dropIfExists('clients_client');
        Schema::dropIfExists('clients_clientgroup');
    }
};
