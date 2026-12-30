<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * URS Module 8: Live class management (FR-019 session creation, FR-021 Google Meet).
 * A session is for one age group at one or more centres (optionally one module). Its roster
 * is built from the matching cohorts; places beyond capacity go on a waitlist.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_sessions', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->foreignId('learning_module_id')->nullable()->constrained()->nullOnDelete();
            $table->string('age_group');
            $table->timestamp('starts_at');
            $table->unsignedSmallInteger('duration_minutes')->default(60);
            $table->unsignedSmallInteger('capacity')->default(30);
            $table->foreignId('trainer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('meeting_url', 500)->nullable();
            $table->string('provider')->default('google_meet');   // google_meet | zoom | teams | other
            $table->string('status')->default('scheduled');      // scheduled | cancelled | completed
            $table->string('cancel_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'starts_at']);
        });

        Schema::create('live_session_centre', function (Blueprint $table) {
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $table->primary(['live_session_id', 'centre_id']);
        });

        Schema::create('live_session_attendees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->foreignId('cohort_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('invited');   // invited | waitlist | present | late | absent | excused
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('marked_at')->nullable();
            $table->timestamps();
            $table->unique(['live_session_id', 'child_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_session_attendees');
        Schema::dropIfExists('live_session_centre');
        Schema::dropIfExists('live_sessions');
    }
};
