<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_version_id')
                ->constrained('report_versions')
                ->cascadeOnDelete();
            $table->foreignId('finding_id')
                ->nullable()
                ->constrained('findings')
                ->nullOnDelete();
            $table->foreignId('user_id')
                ->constrained('users')
                ->restrictOnDelete();
            $table->string('comment_type', 30)->default('general');
            $table->text('comment_text');
            $table->boolean('include_in_pdf')->default(false);
            $table->timestamps();

            $table->index(['report_version_id', 'include_in_pdf'], 'admin_comments_version_include_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_comments');
    }
};