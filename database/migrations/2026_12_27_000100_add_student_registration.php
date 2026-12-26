<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * URS Module 2: Student Registration (FR-003 parent registration, FR-004 child profile).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('phone_verified_at')->nullable()->after('email_verified_at');
            $table->string('consent_version')->nullable()->after('phone_verified_at');   // PDPA notice version accepted
            $table->timestamp('consented_at')->nullable()->after('consent_version');
        });

        Schema::table('children', function (Blueprint $table) {
            $table->date('dob')->nullable()->after('name');
            $table->string('gender')->nullable()->after('dob');                     // male | female
            $table->string('age_group')->nullable()->after('age');                  // little | smart | young
            $table->foreignId('centre_id')->nullable()->after('parent_id')->constrained()->nullOnDelete();
            $table->foreignId('cohort_id')->nullable()->after('centre_id')->constrained()->nullOnDelete();
            $table->timestamp('consented_at')->nullable();                          // parent consent for this child's data
        });

        // One-time codes for email and phone verification.
        Schema::create('verification_codes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('channel');                                              // email | phone
            $table->string('destination');                                          // the email or phone it was sent to
            $table->string('code_hash');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_codes');
        Schema::table('children', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cohort_id');
            $table->dropConstrainedForeignId('centre_id');
            $table->dropColumn(['dob', 'gender', 'age_group', 'consented_at']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['phone_verified_at', 'consent_version', 'consented_at']);
        });
    }
};
