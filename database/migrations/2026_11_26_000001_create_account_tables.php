<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts_firm', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('legal_name')->default('');
            $table->string('logo', 100)->nullable();
            $table->unsignedSmallInteger('fy_start_month')->default(4);
            $table->string('timezone', 50)->default('Asia/Kolkata');
            $table->string('date_format', 20)->default('DD-MM-YYYY');
            $table->unsignedInteger('long_due_days')->default(30);
            $table->boolean('staff_can_create_task')->default(false);
            $table->boolean('staff_can_complete')->default(true);
            $table->boolean('allow_pickup')->default(true);
            $table->unsignedSmallInteger('max_upload_mb')->default(25);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('accounts_branch', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('code', 20);
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->unique(['firm_id', 'code']);
        });

        Schema::create('accounts_user', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->nullable()->constrained('accounts_firm')->cascadeOnDelete();
            $table->string('email', 254)->unique();
            $table->string('password', 128);
            $table->dateTime('last_login', 6)->nullable();
            $table->boolean('is_superuser')->default(false);
            $table->string('phone', 20)->default('');
            $table->string('full_name', 150);
            $table->string('designation', 100)->default('');
            $table->string('system_role', 20)->default('staff')->index();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_staff')->default(false);
            $table->boolean('can_create_tasks')->nullable();
            $table->decimal('hourly_cost', 10, 2)->nullable();
            $table->boolean('must_change_password')->default(false);
            $table->date('joined_on')->nullable();
            $table->date('left_on')->nullable();
            $table->dateTime('created_at', 6);
            $table->dateTime('updated_at', 6);
        });

        Schema::create('accounts_userbranch', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained('accounts_user')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained('accounts_branch')->cascadeOnDelete();
            $table->boolean('is_default')->default(false);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->unique(['user_id', 'branch_id']);
        });

        Schema::create('accounts_auththrottle', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 20)->index();
            $table->string('key', 254)->index();
            $table->string('ip', 64)->default('')->index();
            $table->dateTime('created_at', 6)->index();
            $table->index(['kind', 'key', 'created_at'], 'auth_throttle_key_window');
            $table->index(['kind', 'ip', 'created_at'], 'auth_throttle_ip_window');
        });

        Schema::create('notifications_notificationpreference', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->unique()->constrained('accounts_user')->cascadeOnDelete();
            $table->boolean('email_enabled')->default(true);
            $table->boolean('in_app_enabled')->default(true);
            $table->boolean('digest_enabled')->default(true);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table): void {
            $table->string('email', 254)->primary();
            $table->string('token');
            $table->dateTime('created_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('notifications_notificationpreference');
        Schema::dropIfExists('accounts_auththrottle');
        Schema::dropIfExists('accounts_userbranch');
        Schema::dropIfExists('accounts_user');
        Schema::dropIfExists('accounts_branch');
        Schema::dropIfExists('accounts_firm');
    }
};
