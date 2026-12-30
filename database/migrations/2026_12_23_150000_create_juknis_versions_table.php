<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('juknis_versions', function (Blueprint $table): void {
            $table->id();
            $table->string('version_number', 30)->unique();
            $table->string('title', 200);
            $table->string('source_filename', 255);
            $table->string('storage_disk', 50)->default('private');
            $table->string('document_path', 500);
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('file_size_bytes');
            $table->char('sha256', 64);
            $table->string('status', 20)->default('draft')->index();
            $table->text('notes')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('juknis_versions');
    }
};