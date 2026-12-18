<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * URS Module 1: Centre & Cohort Management (FR-001, FR-002).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Staff accounts: HQ admin, licensee owner, teacher (and later trainer, finance, content).
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->after('role');
            $table->boolean('must_change_password')->default(false)->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('must_change_password');
        });

        Schema::create('licence_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('fee_cents');                  // RM in sen
            $table->unsignedSmallInteger('duration_months')->default(12);
            $table->unsignedInteger('max_students')->nullable();   // null = unlimited
            $table->text('description')->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('centres', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();                      // e.g. MSK-0001
            $table->string('name');
            $table->string('company_name')->nullable();
            $table->string('ssm_number')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->text('address')->nullable();
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('licence_package_id')->nullable()->constrained()->nullOnDelete();
            $table->date('licence_start')->nullable();
            $table->date('licence_end')->nullable();
            $table->string('status')->default('pending');          // pending | active | suspended | terminated (expired is worked out from licence_end)
            $table->unsignedTinyInteger('royalty_hq_percent')->default(60);
            $table->string('bank_name')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->text('bank_account_number')->nullable();       // encrypted
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // Teachers belong to one centre; null = HQ staff.
            $table->foreignId('centre_id')->nullable()->after('role')->constrained()->nullOnDelete();
        });

        Schema::create('licence_fees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $table->foreignId('licence_package_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference')->unique();                 // e.g. LF-202612-0001
            $table->string('description');
            $table->unsignedInteger('amount_cents');
            $table->date('due_date');
            $table->string('status')->default('unpaid');           // unpaid | paid | cancelled
            $table->timestamp('paid_at')->nullable();
            $table->string('paid_via')->nullable();                // gateway | manual
            $table->string('payment_reference')->nullable();
            $table->timestamps();
        });

        // Payments can now be for a subscription plan or a licence fee.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('plan_id')->nullable()->change();
            $table->nullableMorphs('payable');
            $table->string('description')->nullable();
        });

        Schema::create('cohorts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('centre_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->date('intake_month');                          // first day of the intake month
            $table->string('age_group');                           // little | smart | young
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->string('status')->default('planned');          // planned | active | completed
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['centre_id', 'intake_month', 'age_group']);
        });

        Schema::create('cohort_teacher', function (Blueprint $table) {
            $table->foreignId('cohort_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('lead');               // lead | assistant
            $table->primary(['cohort_id', 'user_id']);
        });

        Schema::create('learning_module_teacher', function (Blueprint $table) {
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['learning_module_id', 'user_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');                              // e.g. centre.created
            $table->nullableMorphs('subject');
            $table->json('changes')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('learning_module_teacher');
        Schema::dropIfExists('cohort_teacher');
        Schema::dropIfExists('cohorts');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropMorphs('payable');
            $table->dropColumn('description');
        });
        Schema::dropIfExists('licence_fees');
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('centre_id');
            $table->dropColumn(['is_active', 'must_change_password', 'last_login_at']);
        });
        Schema::dropIfExists('centres');
        Schema::dropIfExists('licence_packages');
    }
};
