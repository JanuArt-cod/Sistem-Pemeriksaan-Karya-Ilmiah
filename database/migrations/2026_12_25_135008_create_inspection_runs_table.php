<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_version_id')
                ->constrained('report_versions')
                ->cascadeOnDelete();
            $table->foreignId('juknis_version_id')
                ->constrained('juknis_versions')
                ->restrictOnDelete();
            $table->unsignedInteger('run_number');
            $table->string('status', 30)->default('queued');
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->timestamp('next_retry_at')->nullable();
            $table->string('engine_version', 40);
            $table->char('rule_set_hash', 64);
            $table->json('summary')->nullable();
            $table->string('last_error_code', 80)->nullable();
            $table->text('last_error_summary')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['report_version_id', 'run_number'], 'inspection_runs_version_run_unique');
            $table->index(['status', 'next_retry_at'], 'inspection_runs_status_retry_idx');
            $table->index(['report_version_id', 'created_at'], 'inspection_runs_version_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_runs');
    }
};