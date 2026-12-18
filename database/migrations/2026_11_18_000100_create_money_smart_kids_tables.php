<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---- Subscriptions ------------------------------------------------
        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('tagline')->nullable();
            $table->unsignedInteger('price_cents')->default(0);   // RM in sen
            $table->string('interval')->default('month');         // month | year
            $table->unsignedTinyInteger('max_children')->default(1);
            $table->unsignedSmallInteger('trial_days')->default(0);
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->string('status');                              // trialing | active | past_due | cancelled | expired
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('plan_id')->constrained();
            $table->unsignedInteger('amount_cents');
            $table->string('gateway');
            $table->string('gateway_reference')->nullable();
            $table->string('status');                              // pending | paid | failed
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
        });

        // ---- Children -----------------------------------------------------
        Schema::create('children', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->constrained('users')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedTinyInteger('age');
            $table->string('avatar')->default('🐷');
            $table->json('owned_avatars')->nullable();
            $table->string('access_code')->unique();
            $table->unsignedInteger('xp')->default(0);
            $table->unsignedSmallInteger('streak_days')->default(0);
            $table->date('last_active_on')->nullable();
            $table->timestamps();
        });

        // ---- Learning content ----------------------------------------------
        Schema::create('learning_modules', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('number')->unique();
            $table->string('slug')->unique();
            $table->string('title');
            $table->string('tier');                                // little | smart | young
            $table->unsignedTinyInteger('age_min');
            $table->unsignedTinyInteger('age_max');
            $table->string('emoji')->default('💰');
            $table->string('color')->default('brand');
            $table->text('summary');
            $table->json('objectives');
            $table->string('game_key');
            $table->json('game_config')->nullable();
            $table->text('mission');
            $table->unsignedInteger('bonus_points');
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        Schema::create('lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('type')->default('story');              // story | video | image | pdf
            $table->text('body')->nullable();
            $table->string('media_path')->nullable();              // uploaded file on the public disk
            $table->string('media_url')->nullable();               // or an external video link (YouTube etc.)
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('quiz_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->text('question');
            $table->json('options');
            $table->unsignedTinyInteger('correct_index');
            $table->text('explanation')->nullable();
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('module_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->timestamp('lesson_done_at')->nullable();
            $table->unsignedSmallInteger('game_score')->nullable();
            $table->timestamp('game_done_at')->nullable();
            $table->unsignedTinyInteger('quiz_score')->nullable();
            $table->unsignedSmallInteger('quiz_attempts')->default(0);
            $table->boolean('perfect_first_try')->default(false);
            $table->timestamp('completed_at')->nullable();
            $table->string('mission_status')->default('none');    // none | submitted | confirmed | rejected
            $table->text('mission_note')->nullable();
            $table->timestamps();
            $table->unique(['child_id', 'learning_module_id']);
        });

        Schema::create('chores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->unsignedSmallInteger('bonus_points');
            $table->string('status')->default('open');             // open | done | confirmed
            $table->timestamp('done_at')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });

        // ---- Bonus Points ledger ---------------------------------------------
        // Every point movement is one row. Balances are the sum per bucket, so the history can always be audited.
        Schema::create('point_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained()->cascadeOnDelete();
            $table->string('bucket');                              // pocket | vault | locked | held
            $table->integer('amount');                             // + credit, - debit
            $table->string('type');
            $table->string('description');
            $table->nullableMorphs('source');
            $table->timestamps();
            $table->index(['child_id', 'bucket']);
        });

        Schema::create('goal_locks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained()->cascadeOnDelete();
            $table->string('goal');
            $table->unsignedInteger('amount');
            $table->timestamp('unlocks_at');
            $table->string('status')->default('locked');           // locked | matured | broken
            $table->unsignedInteger('bonus_paid')->default(0);
            $table->timestamps();
        });

        Schema::create('gold_prices', function (Blueprint $table) {
            $table->id();
            $table->date('price_date')->unique();
            $table->decimal('rm_per_gram', 10, 2);
            $table->timestamps();
        });

        // ---- Redemptions and payouts -----------------------------------------
        Schema::create('redemptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained()->cascadeOnDelete();
            $table->string('reward_type');                         // cash | gold | voucher | donate
            $table->unsignedInteger('points');
            $table->decimal('rm_value', 10, 2);
            $table->decimal('gold_grams', 10, 4)->nullable();
            $table->decimal('gold_rm_per_gram', 10, 2)->nullable();
            $table->string('choice')->nullable();                  // voucher type or charity name
            $table->string('status');                              // cooling_off | awaiting_parent | approved | fulfilled | declined | cancelled
            $table->timestamp('cooling_ends_at');
            $table->timestamp('approved_at')->nullable();
            $table->text('payout_details')->nullable();            // encrypted: bank / gold account given by the parent
            $table->string('payout_reference')->nullable();        // admin's transfer or certificate reference
            $table->timestamp('fulfilled_at')->nullable();
            $table->text('note')->nullable();
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->string('value');
            $table->timestamps();
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained()->cascadeOnDelete();
            $table->string('emoji')->default('⭐');
            $table->string('message');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['activities', 'settings', 'redemptions', 'gold_prices', 'goal_locks', 'point_transactions', 'chores', 'module_progress', 'quiz_questions', 'lessons', 'learning_modules', 'children', 'payments', 'subscriptions', 'plans'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
