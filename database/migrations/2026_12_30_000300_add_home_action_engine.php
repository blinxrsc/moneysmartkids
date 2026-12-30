<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * URS Module 7 (FR-015 home action builder, FR-016 workflow).
 * A module has up to 3 home actions (versioned, in learning_modules.home_actions). When an
 * action's week opens, each child gets an assignment that moves
 * Assigned → In progress → Submitted → Parent verified → (Teacher reviewed →) Completed.
 * The old single "mission" becomes the first home action.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('learning_modules', function (Blueprint $table) {
            $table->json('home_actions')->nullable()->after('mission');
        });

        Schema::create('home_action_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_id')->constrained('children')->cascadeOnDelete();
            $table->foreignId('learning_module_id')->constrained()->cascadeOnDelete();
            $table->uuid('action_uid');
            $table->unsignedBigInteger('module_version_id')->nullable();
            $table->json('action');                       // copy of the action when assigned, so later edits don't change it
            $table->string('status')->default('assigned'); // assigned | in_progress | submitted | parent_verified | completed
            $table->json('checklist_state')->nullable();
            $table->text('note')->nullable();
            $table->string('evidence_path')->nullable();  // private disk
            $table->date('due_on')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('parent_verified_at')->nullable();
            $table->foreignId('parent_verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('teacher_reviewed_at')->nullable();
            $table->foreignId('teacher_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('returned_by')->nullable();    // parent | teacher, when sent back to the child
            $table->string('return_comment')->nullable();
            $table->string('teacher_comment')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('points_awarded')->default(0);
            $table->timestamp('evidence_deleted_at')->nullable();
            $table->timestamps();
            $table->unique(['child_id', 'learning_module_id', 'action_uid']);
            $table->index(['status', 'completed_at']);
        });

        $points = (int) (DB::table('settings')->where('key', 'mission_points')->value('value') ?? 50);
        $action = fn (?string $text, ?string $uid = null) => [
            'uid' => $uid ?? (string) Str::uuid(), 'week' => 2, 'title' => 'Home mission', 'objective' => null,
            'instructions' => $text, 'due_days' => 7, 'checklist' => [], 'evidence' => 'note', 'verification' => 'parent', 'points' => $points,
        ];

        foreach (DB::table('learning_modules')->get(['id', 'mission']) as $m) {
            $live = filled($m->mission) ? [$action($m->mission)] : [];
            DB::table('learning_modules')->where('id', $m->id)->update(['home_actions' => json_encode($live)]);
            foreach (DB::table('module_versions')->where('learning_module_id', $m->id)->get() as $v) {
                $c = json_decode($v->content, true);
                $c['home_actions'] = filled($c['mission'] ?? null) ? [$action($c['mission'], ($c['mission'] ?? null) === $m->mission ? ($live[0]['uid'] ?? null) : null)] : [];
                DB::table('module_versions')->where('id', $v->id)->update(['content' => json_encode($c)]);
            }

            // Missions children already sent or had confirmed carry over.
            if ($live) {
                foreach (DB::table('module_progress')->where('learning_module_id', $m->id)->whereIn('mission_status', ['submitted', 'confirmed', 'rejected'])->get() as $p) {
                    $done = $p->mission_status === 'confirmed';
                    DB::table('home_action_assignments')->insert([
                        'child_id' => $p->child_id, 'learning_module_id' => $m->id, 'action_uid' => $live[0]['uid'], 'action' => json_encode($live[0]),
                        'status' => $done ? 'completed' : ($p->mission_status === 'submitted' ? 'submitted' : 'in_progress'),
                        'note' => $p->mission_note, 'submitted_at' => $p->mission_status !== 'rejected' ? $p->updated_at : null,
                        'returned_by' => $p->mission_status === 'rejected' ? 'parent' : null,
                        'completed_at' => $done ? $p->updated_at : null, 'parent_verified_at' => $done ? $p->updated_at : null,
                        'points_awarded' => $done ? $points : 0, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('home_action_assignments');
        Schema::table('learning_modules', fn (Blueprint $t) => $t->dropColumn('home_actions'));
    }
};
