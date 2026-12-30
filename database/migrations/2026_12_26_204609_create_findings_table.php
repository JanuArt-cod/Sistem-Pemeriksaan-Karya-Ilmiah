<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('inspection_run_id')
                ->constrained('inspection_runs')
                ->cascadeOnDelete();
            $table->foreignId('inspection_rule_id')
                ->nullable()
                ->constrained('inspection_rules')
                ->restrictOnDelete();
            $table->foreignId('document_block_id')
                ->nullable()
                ->constrained('document_blocks')
                ->nullOnDelete();
            $table->string('finding_code', 20);
            $table->string('source_type', 30);
            $table->string('category', 40);
            $table->string('severity', 20);
            $table->boolean('is_ai_indicator')->default(false);
            $table->boolean('include_in_pdf_default')->default(true);
            $table->string('section_code', 40)->nullable();
            $table->string('section_title', 200)->nullable();
            $table->string('subsection_code', 40)->nullable();
            $table->string('subsection_title', 200)->nullable();
            $table->string('paragraph_code', 30)->nullable();
            $table->unsignedInteger('page_number')->nullable();
            $table->text('quote_text')->nullable();
            $table->unsignedInteger('start_offset')->nullable();
            $table->unsignedInteger('end_offset')->nullable();
            $table->text('original_text')->nullable();
            $table->text('explanation');
            $table->text('suggestion')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['inspection_run_id', 'finding_code'], 'findings_run_code_unique');
            $table->index(['inspection_run_id', 'category', 'severity'], 'findings_run_cat_sev_idx');
            $table->index(['inspection_run_id', 'is_ai_indicator'], 'findings_run_ai_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('findings');
    }
};