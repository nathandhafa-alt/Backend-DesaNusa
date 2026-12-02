<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('partners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('partner_type', ['individual', 'company', 'organization', 'institution', 'other'])->default('organization');
            $table->string('organization_name')->nullable();
            $table->string('business_sector')->nullable();
            $table->text('profile_description')->nullable();
            $table->text('address')->nullable();
            $table->string('contact_phone', 30)->nullable();
            $table->string('representative_name')->nullable();
            $table->enum('verification_status', ['unverified', 'pending', 'verified', 'rejected'])->default('unverified');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('investment_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('investment_opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('village_id')->constrained('villages')->cascadeOnDelete();
            $table->foreignId('investment_category_id')->nullable()->constrained('investment_categories')->nullOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->text('current_condition')->nullable();
            $table->text('potential_summary')->nullable();
            $table->text('needs_summary')->nullable();
            $table->string('cooperation_scheme')->nullable();
            $table->decimal('estimated_cost', 15, 2)->nullable();
            $table->text('location_details')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('contact_person')->nullable();
            $table->string('contact_info')->nullable();
            $table->enum('status', ['draft', 'review', 'published', 'closed', 'archived'])->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('investment_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_opportunity_id')->constrained('investment_opportunities')->cascadeOnDelete();
            $table->foreignId('partner_id')->constrained('partners')->cascadeOnDelete();
            $table->string('proposal_title');
            $table->text('description')->nullable();
            $table->text('support_form')->nullable();
            $table->text('execution_plan')->nullable();
            $table->text('financing_plan')->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', [
                'submitted',
                'under_review',
                'need_revision',
                'approved_for_discussion',
                'in_negotiation',
                'accepted',
                'rejected',
                'withdrawn',
                'completed',
            ])->default('submitted');
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('proposal_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_submission_id')->constrained('investment_submissions')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title')->nullable();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('submission_status_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_submission_id')->constrained('investment_submissions')->cascadeOnDelete();
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 50)->nullable();
            $table->string('to_status', 50);
            $table->text('notes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_status_histories');
        Schema::dropIfExists('proposal_documents');
        Schema::dropIfExists('investment_submissions');
        Schema::dropIfExists('investment_opportunities');
        Schema::dropIfExists('investment_categories');
        Schema::dropIfExists('partners');
    }
};