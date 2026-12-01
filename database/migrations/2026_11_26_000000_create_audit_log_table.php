<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // MySQL commits table creation even if the subsequent trigger DDL fails.
        if (! Schema::hasTable('common_auditlog')) {
            Schema::create('common_auditlog', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->uuid('firm_id')->index();
                $table->uuid('actor_user_id')->nullable()->index();
                $table->string('actor_type', 10)->default('user');
                $table->string('action', 100)->index();
                $table->string('entity_type', 100)->index();
                $table->string('entity_id', 100)->index();
                $table->json('old_value')->nullable();
                $table->json('new_value')->nullable();
                $table->ipAddress('ip')->nullable();
                $table->text('user_agent');
                $table->dateTime('created_at', 6)->index();
                $table->index(['firm_id', 'created_at']);
                $table->index(['entity_type', 'entity_id']);
            });
        }

        foreach (['UPDATE', 'DELETE'] as $operation) {
            $name = 'auditlog_no_'.strtolower($operation);
            $message = "common_auditlog is append-only: {$operation} refused";

            match (DB::getDriverName()) {
                'mysql' => DB::unprepared("CREATE TRIGGER IF NOT EXISTS {$name} BEFORE {$operation} ON common_auditlog FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = '{$message}'"),
                'sqlite' => DB::unprepared("CREATE TRIGGER IF NOT EXISTS {$name} BEFORE {$operation} ON common_auditlog BEGIN SELECT RAISE(ABORT, '{$message}'); END"),
            };
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('common_auditlog');
    }
};
