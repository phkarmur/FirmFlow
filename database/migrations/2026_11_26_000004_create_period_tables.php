<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('periods_financialyear', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('firm_id')->constrained('accounts_firm')->cascadeOnDelete();
            $table->string('label', 20);
            $table->date('start_date');
            $table->date('end_date');
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->unique(['firm_id', 'label']);
            $table->index(['firm_id', 'start_date']);
        });
        Schema::create('periods_period', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('fy_id')->constrained('periods_financialyear')->cascadeOnDelete();
            $table->string('kind', 10)->index();
            $table->string('label', 50);
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedSmallInteger('sequence')->default(1);
            $table->dateTime('created_at', 6)->index();
            $table->dateTime('updated_at', 6);
            $table->unique(['fy_id', 'kind', 'sequence']);
            $table->index(['kind', 'start_date', 'end_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('periods_period');
        Schema::dropIfExists('periods_financialyear');
    }
};
