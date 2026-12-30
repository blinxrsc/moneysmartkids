<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * URS Module 6 (FR-013 story builder, FR-014 student story journey).
 * An "interactive" lesson holds a story: characters and scenes (narration, question,
 * choice/branch, ending). Each lesson gets a uid that stays the same across module
 * versions, so a child's saved place survives a new publish.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->uuid('uid')->nullable()->after('id')->index();
            $table->json('story')->nullable()->after('body');
        });

        Schema::create('story_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->uuid('lesson_uid');
            $table->string('scene_id')->nullable();
            $table->json('path')->nullable();       // scene ids visited, in order
            $table->json('answers')->nullable();    // scene id => {attempts, correct, first_try}
            $table->json('choices')->nullable();    // scene id => choice index
            $table->unsignedTinyInteger('score')->nullable();
            $table->unsignedTinyInteger('best_score')->nullable();
            $table->string('ending_id')->nullable();
            $table->unsignedSmallInteger('plays')->default(1);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['child_id', 'lesson_uid']);
        });

        // Give every lesson a uid, and copy the uids into the versions that hold the same lessons.
        foreach (DB::table('learning_modules')->pluck('id') as $moduleId) {
            $rows = DB::table('lessons')->where('learning_module_id', $moduleId)->orderBy('week')->orderBy('sort')->get();
            foreach ($rows as $row) {
                DB::table('lessons')->where('id', $row->id)->update(['uid' => (string) Str::uuid()]);
            }
            $live = DB::table('lessons')->where('learning_module_id', $moduleId)->orderBy('week')->orderBy('sort')->get(['uid', 'title', 'week']);
            foreach (DB::table('module_versions')->where('learning_module_id', $moduleId)->get() as $v) {
                $content = json_decode($v->content, true);
                foreach ($content['lessons'] ?? [] as $i => $l) {
                    $match = $live->first(fn ($r) => $r->title === ($l['title'] ?? null) && (int) $r->week === (int) ($l['week'] ?? 0));
                    $content['lessons'][$i]['uid'] = $match?->uid ?? (string) Str::uuid();
                    $content['lessons'][$i]['story'] = $l['story'] ?? null;
                }
                DB::table('module_versions')->where('id', $v->id)->update(['content' => json_encode($content)]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('story_progress');
        Schema::table('lessons', fn (Blueprint $t) => $t->dropColumn(['uid', 'story']));
    }
};
