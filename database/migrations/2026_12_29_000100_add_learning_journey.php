<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * URS Module 4 (FR-009, FR-010): each age group has up to 12 monthly modules, each module
 * runs in four weeks, and every cohort is released the modules on its own schedule.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_modules', function (Blueprint $table) {
            $table->unsignedTinyInteger('sequence')->nullable()->after('number');   // month 1–12 of the age group's journey
            $table->json('week_notes')->nullable()->after('mission');                // short plan per week, shown to teachers and parents
            $table->unique(['tier', 'sequence']);
        });

        Schema::table('lessons', function (Blueprint $table) {
            $table->unsignedTinyInteger('week')->default(2)->after('learning_module_id');
            $table->string('audience')->default('kid')->after('week');               // kid | parent | teacher
        });

        Schema::table('cohorts', function (Blueprint $table) {
            $table->date('starts_on')->nullable()->after('intake_month');           // first class day; defaults to the 1st of the intake month
            $table->boolean('journey_open')->default(false)->after('status');        // HQ override: everything released now
        });

        Schema::create('cohort_module_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cohort_id')->constrained()->cascadeOnDelete();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->date('starts_on')->nullable();
            $table->boolean('shift_following')->default(true);
            $table->boolean('held')->default(false);
            $table->boolean('open_all')->default(false);
            $table->string('note')->nullable();
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['cohort_id', 'learning_module_id']);
        });

        // Existing modules take months 1, 2, 3… within their age group, in their current order.
        foreach (DB::table('learning_modules')->orderBy('number')->get(['id', 'tier'])->groupBy('tier') as $rows) {
            foreach ($rows->values() as $i => $row) {
                if ($i < 12) {
                    DB::table('learning_modules')->where('id', $row->id)->update(['sequence' => $i + 1]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cohort_module_overrides');
        Schema::table('cohorts', fn (Blueprint $t) => $t->dropColumn(['starts_on', 'journey_open']));
        Schema::table('lessons', fn (Blueprint $t) => $t->dropColumn(['week', 'audience']));
        Schema::table('learning_modules', function (Blueprint $table) {
            $table->dropUnique(['tier', 'sequence']);
            $table->dropColumn(['sequence', 'week_notes']);
        });
    }
};
