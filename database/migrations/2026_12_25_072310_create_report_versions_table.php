<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('submission_id')->constrained('submissions')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->string('source_filename', 255);
            $table->string('storage_disk', 50)->default('private');
            $table->string('docx_path', 500);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size_bytes');
            $table->char('sha256', 64);
            $table->string('processing_status', 30)->default('uploaded');
            $table->timestamp('uploaded_at')->useCurrent();
            $table->timestamps();

            $table->unique(['submission_id', 'version_number'], 'report_versions_submission_version_unique');
            $table->index(['submission_id', 'created_at'], 'report_versions_submission_created_idx');
            $table->index(['processing_status', 'created_at'], 'report_versions_status_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_versions');
    }
};