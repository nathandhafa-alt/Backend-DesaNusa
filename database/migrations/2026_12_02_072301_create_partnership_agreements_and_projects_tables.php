<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('partnership_agreements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_submission_id')->constrained('investment_submissions')->cascadeOnDelete();
            $table->string('document_number')->nullable();
            $table->text('scope_of_work')->nullable();
            $table->text('rights_and_obligations')->nullable();
            $table->string('duration_period')->nullable();
            $table->date('agreed_at')->nullable();
            $table->string('disk', 30)->default('local');
            $table->string('document_path')->nullable();
            $table->enum('status', ['draft', 'active', 'expired', 'terminated', 'archived'])->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('partnership_projects', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_agreement_id')->constrained('partnership_agreements')->cascadeOnDelete();
            $table->foreignId('village_id')->constrained('villages')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->date('start_date')->nullable();
            $table->date('target_end_date')->nullable();
            $table->enum('status', ['planning', 'in_progress', 'on_hold', 'completed', 'cancelled'])->default('planning');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('project_updates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_project_id')->constrained('partnership_projects')->cascadeOnDelete();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('progress_summary')->nullable();
            $table->unsignedTinyInteger('progress_percentage')->default(0);
            $table->text('issues_notes')->nullable();
            $table->text('evaluation_notes')->nullable();
            $table->date('reported_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_updates');
        Schema::dropIfExists('partnership_projects');
        Schema::dropIfExists('partnership_agreements');
    }
};