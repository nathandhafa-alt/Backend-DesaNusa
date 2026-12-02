<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tourism_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('tourism_destinations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('village_id')->constrained('villages')->cascadeOnDelete();
            $table->foreignId('tourism_category_id')->nullable()->constrained('tourism_categories')->nullOnDelete();
            $table->string('name');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->text('address')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('ticket_price', 12, 2)->nullable();
            $table->string('operational_hours')->nullable();
            $table->text('access_info')->nullable();
            $table->text('homestay_info')->nullable();
            $table->string('manager_name')->nullable();
            $table->string('manager_contact', 50)->nullable();
            $table->enum('operation_status', ['active', 'inactive', 'in_development'])->default('active');
            $table->enum('publication_status', ['draft', 'review', 'published', 'archived'])->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('tourism_facilities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tourism_destination_id')->constrained('tourism_destinations')->cascadeOnDelete();
            $table->string('name');
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('tourism_packages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tourism_destination_id')->constrained('tourism_destinations')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->decimal('price', 12, 2)->nullable();
            $table->string('duration')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('tourism_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tourism_destination_id')->nullable()->constrained('tourism_destinations')->nullOnDelete();
            $table->foreignId('village_id')->constrained('villages')->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->dateTime('start_at');
            $table->dateTime('end_at')->nullable();
            $table->string('location')->nullable();
            $table->timestamps();
        });

        Schema::create('tourism_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tourism_destination_id')->constrained('tourism_destinations')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reviewer_name')->nullable();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tourism_reviews');
        Schema::dropIfExists('tourism_events');
        Schema::dropIfExists('tourism_packages');
        Schema::dropIfExists('tourism_facilities');
        Schema::dropIfExists('tourism_destinations');
        Schema::dropIfExists('tourism_categories');
    }
};