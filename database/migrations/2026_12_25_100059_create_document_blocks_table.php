<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_blocks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_version_id')
                ->constrained('report_versions')
                ->cascadeOnDelete();
            $table->foreignId('parent_block_id')
                ->nullable()
                ->constrained('document_blocks')
                ->nullOnDelete();
            $table->unsignedInteger('block_order');
            $table->string('block_type', 30);
            $table->string('section_code', 40)->nullable();
            $table->string('section_title', 200)->nullable();
            $table->string('subsection_code', 40)->nullable();
            $table->string('subsection_title', 200)->nullable();
            $table->string('paragraph_code', 30)->nullable();
            $table->longText('text_content')->nullable();
            $table->string('style_name', 120)->nullable();
            $table->json('format_metadata')->nullable();
            $table->unsignedInteger('page_number')->nullable();
            $table->timestamps();

            $table->unique(['report_version_id', 'block_order'], 'document_blocks_version_order_unique');
            $table->index(['report_version_id', 'section_code', 'subsection_code'], 'document_blocks_version_section_idx');
            $table->index(['report_version_id', 'paragraph_code'], 'document_blocks_version_paragraph_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_blocks');
    }
};