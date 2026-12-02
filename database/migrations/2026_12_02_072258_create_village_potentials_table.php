<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('village_potentials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('village_id')->constrained('villages')->cascadeOnDelete();
            $table->string('title');
            $table->string('slug')->unique();
            $table->enum('category', [
                'agriculture',
                'plantation',
                'fishery',
                'livestock',
                'natural_resources',
                'local_craft',
                'culture_tradition',
                'human_resources',
                'education',
                'other_economy',
            ])->index();
            $table->text('description')->nullable();
            $table->text('current_condition')->nullable();
            $table->string('development_status', 100)->nullable();
            $table->text('development_needs')->nullable();
            $table->string('estimated_scale')->nullable();
            $table->text('location_details')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->enum('status', ['draft', 'published', 'archived'])->default('draft');
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('village_potentials');
    }
};