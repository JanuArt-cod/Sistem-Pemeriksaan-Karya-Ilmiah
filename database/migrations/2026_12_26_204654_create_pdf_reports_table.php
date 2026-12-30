<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_run_id')
                ->constrained('inspection_runs')
                ->cascadeOnDelete();
            $table->unsignedInteger('report_number');
            $table->string('report_type', 30);
            $table->string('status', 20)->default('generating');
            $table->string('storage_disk', 50)->default('private');
            $table->string('pdf_path', 500)->nullable();
            $table->unsignedBigInteger('file_size_bytes')->nullable();
            $table->boolean('includes_ai_indicators')->default(false);
            $table->foreignId('generated_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->text('generation_error')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->unique(['inspection_run_id', 'report_number'], 'pdf_reports_run_number_unique');
            $table->index(['inspection_run_id', 'status'], 'pdf_reports_run_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_reports');
    }
};