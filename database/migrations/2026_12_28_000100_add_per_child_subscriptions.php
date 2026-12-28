<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * URS Module 3 (FR-005, FR-006, FR-008): subscriptions per child, payments that
 * cover one or more children, saved cards for auto-renewal and a grace period.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('gateway');
            $table->text('token');                        // gateway's card token, encrypted
            $table->string('brand')->nullable();
            $table->string('last4', 4)->nullable();
            $table->unsignedTinyInteger('exp_month')->nullable();
            $table->unsignedSmallInteger('exp_year')->nullable();
            $table->timestamps();
        });

        Schema::table('subscriptions', function (Blueprint $table) {
            $table->foreignId('child_id')->nullable()->after('user_id')->constrained('children')->cascadeOnDelete();
            $table->timestamp('current_period_start')->nullable()->after('trial_ends_at');
            $table->boolean('auto_renew')->default(false)->after('current_period_end');
            $table->foreignId('payment_method_id')->nullable()->after('auto_renew')->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('renewal_attempts')->default(0);
            $table->timestamp('last_renewal_attempt_at')->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->unique('child_id');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('reference')->nullable()->unique()->after('id');
            $table->string('method')->nullable()->after('gateway');        // fpx | card | manual
            $table->boolean('is_renewal')->default(false)->after('method');
            $table->string('failure_reason')->nullable()->after('status');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('note')->nullable();
            $table->index(['status', 'paid_at']);
        });

        Schema::create('payment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('child_id')->nullable()->constrained('children')->nullOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->foreignId('centre_id')->nullable()->constrained()->nullOnDelete();   // the child's centre when paid, for the royalty report
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_items');
        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(['status', 'paid_at']);
            $table->dropConstrainedForeignId('recorded_by');
            $table->dropColumn(['reference', 'method', 'is_renewal', 'failure_reason', 'note']);
        });
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropUnique(['child_id']);
            $table->dropConstrainedForeignId('payment_method_id');
            $table->dropConstrainedForeignId('child_id');
            $table->dropColumn(['current_period_start', 'auto_renew', 'renewal_attempts', 'last_renewal_attempt_at', 'reminded_at']);
        });
        Schema::dropIfExists('payment_methods');
    }
};
