<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('partnership_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('investment_submission_id')->unique()->constrained('investment_submissions')->cascadeOnDelete();
            $table->string('subject')->nullable();
            $table->timestamps();
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_conversation_id')->constrained('partnership_conversations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('participant_role', 50)->nullable();
            $table->timestamps();
            $table->unique(['partnership_conversation_id', 'user_id'], 'conv_part_conv_user_uq');
        });

        Schema::create('partnership_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_conversation_id')->constrained('partnership_conversations')->cascadeOnDelete();
            $table->foreignId('sender_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('message_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_message_id')->constrained('partnership_messages')->cascadeOnDelete();
            $table->string('disk', 30)->default('local');
            $table->string('path');
            $table->string('file_name');
            $table->unsignedBigInteger('file_size')->nullable();
            $table->timestamps();
        });

        Schema::create('message_read_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_message_id')->constrained('partnership_messages')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamp('read_at')->useCurrent();
            $table->unique(['partnership_message_id', 'user_id'], 'msg_read_msg_user_uq');
        });

        Schema::create('partnership_meetings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_conversation_id')->constrained('partnership_conversations')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->dateTime('scheduled_at');
            $table->string('location_or_link')->nullable();
            $table->text('agenda')->nullable();
            $table->enum('status', ['proposed', 'confirmed', 'rescheduled', 'completed', 'cancelled'])->default('proposed');
            $table->timestamps();
        });

        Schema::create('meeting_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_meeting_id')->constrained('partnership_meetings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->enum('response_status', ['invited', 'accepted', 'declined'])->default('invited');
            $table->timestamps();
            $table->unique(['partnership_meeting_id', 'user_id'], 'meet_part_meet_user_uq');
        });

        Schema::create('meeting_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('partnership_meeting_id')->constrained('partnership_meetings')->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('summary');
            $table->text('action_items')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_notes');
        Schema::dropIfExists('meeting_participants');
        Schema::dropIfExists('partnership_meetings');
        Schema::dropIfExists('message_read_receipts');
        Schema::dropIfExists('message_attachments');
        Schema::dropIfExists('partnership_messages');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('partnership_conversations');
    }
};