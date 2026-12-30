<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_rule_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_run_id')
                ->constrained('inspection_runs')
                ->cascadeOnDelete();
            $table->foreignId('inspection_rule_id')
                ->constrained('inspection_rules')
                ->restrictOnDelete();
            $table->string('result_status', 30);
            $table->text('result_summary')->nullable();
            $table->json('result_data')->nullable();
            $table->timestamp('evaluated_at')->nullable();
            $table->timestamps();

            $table->unique(['inspection_run_id', 'inspection_rule_id'], 'inspection_rule_results_run_rule_unique');
            $table->index(['inspection_run_id', 'result_status'], 'inspection_rule_results_run_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_rule_results');
    }
};