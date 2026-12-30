<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * URS Module 5 (FR-011 module builder, FR-012 versioning).
 *
 * The live module (learning_modules + lessons + quiz_questions) is always the published
 * content that children, parents and teachers see. All editing happens in a draft version
 * (module_versions.content), which moves Draft → Review → Published. Publishing copies the
 * draft into the live module; every published version is kept, so nothing is overwritten
 * and older versions can be restored. Progress stays linked to the module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_modules', function (Blueprint $table) {
            $table->string('status')->default('published')->after('is_published');   // draft | published | archived
            $table->unsignedTinyInteger('duration_weeks')->default(4)->after('sequence');
            $table->string('thumbnail_path')->nullable()->after('color');
            $table->text('teacher_activity')->nullable()->after('mission');
            $table->text('parent_activity')->nullable()->after('teacher_activity');
            $table->text('kid_activity')->nullable()->after('parent_activity');
            $table->unsignedBigInteger('published_version_id')->nullable()->after('status');
        });

        Schema::create('module_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('number');
            $table->string('status');        // draft | review | published | superseded | discarded
            $table->json('content');
            $table->string('change_note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_comment')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['learning_module_id', 'number']);
            $table->index(['learning_module_id', 'status']);
        });

        Schema::table('module_progress', function (Blueprint $table) {
            $table->unsignedBigInteger('module_version_id')->nullable()->after('learning_module_id');   // version the child completed
        });

        // Existing modules: published ones get version 1 = what children see today; hidden ones start as drafts.
        foreach (DB::table('learning_modules')->orderBy('id')->get() as $m) {
            $content = [
                'title' => $m->title, 'emoji' => $m->emoji, 'color' => $m->color, 'summary' => $m->summary,
                'objectives' => json_decode($m->objectives ?? '[]', true) ?: [], 'mission' => $m->mission,
                'bonus_points' => (int) $m->bonus_points, 'age_min' => (int) $m->age_min, 'age_max' => (int) $m->age_max,
                'duration_weeks' => 4, 'thumbnail_path' => null, 'teacher_activity' => null, 'parent_activity' => null, 'kid_activity' => null,
                'week_notes' => json_decode($m->week_notes ?? 'null', true), 'game_key' => $m->game_key,
                'game_config' => json_decode($m->game_config ?? 'null', true),
                'lessons' => DB::table('lessons')->where('learning_module_id', $m->id)->orderBy('week')->orderBy('sort')->get()
                    ->map(fn ($l) => ['week' => (int) $l->week, 'audience' => $l->audience, 'title' => $l->title, 'type' => $l->type, 'body' => $l->body, 'media_path' => $l->media_path, 'media_url' => $l->media_url])->values()->all(),
                'questions' => DB::table('quiz_questions')->where('learning_module_id', $m->id)->orderBy('sort')->get()
                    ->map(fn ($q) => ['question' => $q->question, 'options' => json_decode($q->options, true), 'correct_index' => (int) $q->correct_index, 'explanation' => $q->explanation])->values()->all(),
            ];
            $published = (bool) $m->is_published;
            $id = DB::table('module_versions')->insertGetId([
                'learning_module_id' => $m->id, 'number' => 1, 'status' => $published ? 'published' : 'draft',
                'content' => json_encode($content), 'change_note' => $published ? 'Content before versioning' : null,
                'published_at' => $published ? now() : null, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('learning_modules')->where('id', $m->id)->update(['status' => $published ? 'published' : 'draft', 'published_version_id' => $published ? $id : null]);
        }
    }

    public function down(): void
    {
        Schema::table('module_progress', fn (Blueprint $t) => $t->dropColumn('module_version_id'));
        Schema::dropIfExists('module_versions');
        Schema::table('learning_modules', fn (Blueprint $t) => $t->dropColumn(['status', 'duration_weeks', 'thumbnail_path', 'teacher_activity', 'parent_activity', 'kid_activity', 'published_version_id']));
    }
};
