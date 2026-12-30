<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('submissions', function (Blueprint $table): void {
            $table->id();
            $table->string('reference_number', 40)->unique();
            $table->char('access_token_hash', 64)->unique();
            $table->foreignId('juknis_version_id')->constrained('juknis_versions')->restrictOnDelete();
            $table->string('student_name', 150);
            $table->string('class_name', 50);
            $table->string('nis', 40);
            $table->string('internship_place', 200);
            $table->string('whatsapp', 30);
            $table->string('status', 25)->default('active');
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at'], 'submissions_status_created_at_idx');
            $table->index(['nis', 'class_name'], 'submissions_nis_class_idx');
            $table->index('class_name', 'submissions_class_name_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submissions');
    }
};