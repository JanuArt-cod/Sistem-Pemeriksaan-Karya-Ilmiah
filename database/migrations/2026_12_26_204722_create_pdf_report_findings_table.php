<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pdf_report_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pdf_report_id')
                ->constrained('pdf_reports')
                ->cascadeOnDelete();
            $table->foreignId('finding_id')
                ->constrained('findings')
                ->cascadeOnDelete();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['pdf_report_id', 'finding_id'], 'pdf_report_findings_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pdf_report_findings');
    }
};