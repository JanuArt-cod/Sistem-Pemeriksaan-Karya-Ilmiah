<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inspection_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('juknis_version_id')->constrained('juknis_versions')->restrictOnDelete();
            $table->string('rule_code', 40);
            $table->string('title', 200);
            $table->string('category', 40);
            $table->string('check_method', 40);
            $table->string('target_section', 100)->nullable();
            $table->text('rule_definition');
            $table->json('parameters')->nullable();
            $table->text('failure_message')->nullable();
            $table->text('suggestion_template')->nullable();
            $table->string('severity', 20)->default('medium');
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['juknis_version_id', 'rule_code'], 'inspection_rules_version_code_unique');
            $table->index(['juknis_version_id', 'category', 'is_enabled'], 'inspection_rules_version_cat_enabled_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inspection_rules');
    }
};