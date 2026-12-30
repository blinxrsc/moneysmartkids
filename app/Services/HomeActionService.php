<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Child;
use App\Models\HomeActionAssignment;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Home action workflow (URS FR-016):
 * Assigned → In progress → Submitted → Parent verified → Teacher reviewed → Completed.
 * - Assigned: automatically when the action's week opens on the child's journey.
 * - In progress: the child ticks the checklist (or is sent back by the parent or teacher).
 * - Submitted: every checklist item ticked, plus the evidence the action asks for.
 * - Parent verified: the parent confirms. If the action needs only the parent, or the child
 *   has no teacher yet, this also completes it.
 * - Teacher reviewed → Completed: a teacher of the child's cohort (or HQ) approves.
 * Points are paid once, on completion. Photos are kept on the private disk.
 */
class HomeActionService
{
    public const DISK = 'local';

    public function __construct(private JourneyService $journey, private PointsService $points) {}

    /** Creates assignments for actions whose week has opened, and returns all of the child's assignments. */
    public function sync(Child $child): Collection
    {
        $path = $this->journey->forChild($child->loadMissing('cohort'));
        $have = HomeActionAssignment::where('child_id', $child->id)->get(['learning_module_id', 'action_uid'])
            ->map(fn ($a) => $a->learning_module_id.':'.$a->action_uid)->flip();
        foreach ($path as $e) {
            $m = $e['module'];
            if (! $m) {
                continue;
            }
            foreach ($m->home_actions ?? [] as $action) {
                $week = $e['weeks'][$action['week']] ?? null;
                if (! ($week['open'] ?? false) || $have->has($m->id.':'.$action['uid'])) {
                    continue;
                }
                HomeActionAssignment::firstOrCreate(
                    ['child_id' => $child->id, 'learning_module_id' => $m->id, 'action_uid' => $action['uid']],
                    ['action' => $action, 'module_version_id' => $m->published_version_id, 'status' => 'assigned',
                        'due_on' => Carbon::parse($week['starts_on'])->addDays($action['due_days'] ?? 7)->toDateString()],
                );
            }
        }

        return HomeActionAssignment::where('child_id', $child->id)->with('module:id,title,emoji,slug')->orderByDesc('created_at')->get();
    }

    public function toggle(HomeActionAssignment $a, int $index, bool $done): void
    {
        $this->expect($a, ['assigned', 'in_progress']);
        $items = $a->action['checklist'] ?? [];
        if (! array_key_exists($index, $items)) {
            throw ValidationException::withMessages(['index' => 'That item isn\'t on the checklist.']);
        }
        $state = array_pad($a->checklist_state ?? [], count($items), false);
        $state[$index] = $done;
        $a->update(['checklist_state' => $state, 'status' => 'in_progress', 'started_at' => $a->started_at ?? now()]);
    }

    public function submit(HomeActionAssignment $a, ?string $note, ?UploadedFile $photo): void
    {
        $this->expect($a, ['assigned', 'in_progress']);
        $items = $a->action['checklist'] ?? [];
        $state = array_pad($a->checklist_state ?? [], count($items), false);
        if (in_array(false, $state, true)) {
            throw ValidationException::withMessages(['checklist' => 'Tick every step on the checklist first.']);
        }
        $note = trim((string) $note) ?: null;
        $hasPhoto = $photo || $a->evidence_path;
        $rule = $a->action['evidence'] ?? 'none';
        $missing = match ($rule) {
            'note' => ! $note ? 'Write a short note for your parent.' : null,
            'photo' => ! $hasPhoto ? 'Add a photo of what you did.' : null,
            'photo_or_note' => ! $note && ! $hasPhoto ? 'Add a photo or write a short note.' : null,
            default => null,
        };
        if ($missing) {
            throw ValidationException::withMessages(['evidence' => $missing]);
        }
        $path = $a->evidence_path;
        if ($photo) {
            $path && Storage::disk(self::DISK)->delete($path);
            $path = $photo->store("home-actions/{$a->child_id}", self::DISK);
        }
        $a->update(['status' => 'submitted', 'note' => $note, 'evidence_path' => $path, 'submitted_at' => now(), 'started_at' => $a->started_at ?? now(), 'returned_by' => null, 'return_comment' => null]);
    }

    public function parentVerify(HomeActionAssignment $a, User $parent): void
    {
        DB::transaction(function () use ($a, $parent) {
            $a = $this->lock($a);
            $this->expect($a, ['submitted']);
            $a->update(['status' => 'parent_verified', 'parent_verified_at' => now(), 'parent_verified_by' => $parent->id]);
            if (! $this->needsTeacher($a)) {
                $this->complete($a);
            }
        });
    }

    public function teacherApprove(HomeActionAssignment $a, User $teacher, ?string $comment): void
    {
        DB::transaction(function () use ($a, $teacher, $comment) {
            $a = $this->lock($a);
            $this->expect($a, ['parent_verified']);
            $a->update(['teacher_reviewed_at' => now(), 'teacher_reviewed_by' => $teacher->id, 'teacher_comment' => $comment]);
            $this->complete($a);
            AuditLog::record('home_action.teacher_approved', $a, ['child_id' => $a->child_id]);
        });
    }

    /** Parent (from Submitted) or teacher (from Parent verified) sends it back to the child with a comment. */
    public function sendBack(HomeActionAssignment $a, string $by, string $comment): void
    {
        $this->expect($a, $by === 'teacher' ? ['parent_verified'] : ['submitted']);
        $a->update(['status' => 'in_progress', 'returned_by' => $by, 'return_comment' => $comment, 'parent_verified_at' => null, 'parent_verified_by' => null]);
    }

    /** Teachers of the child's cohort; HQ can always review. */
    public function canReview(User $user, HomeActionAssignment $a): bool
    {
        if ($user->role === User::ADMIN) {
            return true;
        }
        $cohort = $a->child?->cohort;

        return $cohort && in_array($user->role, [User::TEACHER, User::TRAINER]) && $cohort->teachers()->whereKey($user->id)->exists();
    }

    /** Teacher review applies when the action asks for it and the child has a cohort with a teacher. */
    public function needsTeacher(HomeActionAssignment $a): bool
    {
        return ($a->action['verification'] ?? 'parent') === 'parent_teacher' && ($a->child->cohort?->teachers()->exists() ?? false);
    }

    /** Deletes photos of actions completed longer ago than the retention setting. Returns how many. */
    public function pruneEvidence(): int
    {
        $n = 0;
        HomeActionAssignment::whereNotNull('evidence_path')->where('status', 'completed')
            ->where('completed_at', '<', now()->subDays(Setting::get('evidence_retention_days')))
            ->each(function ($a) use (&$n) {
                Storage::disk(self::DISK)->delete($a->evidence_path);
                $a->update(['evidence_path' => null, 'evidence_deleted_at' => now()]);
                $n++;
            });

        return $n;
    }

    private function complete(HomeActionAssignment $a): void
    {
        if ($a->status === 'completed') {
            return;
        }
        $pts = (int) ($a->action['points'] ?? 0);
        $a->update(['status' => 'completed', 'completed_at' => now(), 'points_awarded' => $pts]);
        $child = Child::whereKey($a->child_id)->lockForUpdate()->first();
        $this->points->credit($child, 'pocket', $pts, 'home_action', 'Home action: '.($a->action['title'] ?? ''), $a->module);
        $this->points->log($child, '🏠', "{$child->name} completed the home action \"{$a->action['title']}\"".($pts ? " (+{$pts} BP)" : ''));
    }

    private function lock(HomeActionAssignment $a): HomeActionAssignment
    {
        return HomeActionAssignment::whereKey($a->id)->lockForUpdate()->with(['child.cohort', 'module'])->firstOrFail();
    }

    private function expect(HomeActionAssignment $a, array $statuses): void
    {
        if (! in_array($a->status, $statuses, true)) {
            throw ValidationException::withMessages(['status' => 'This home action is '.(HomeActionAssignment::LABELS[$a->status] ?? $a->status).' and can\'t be changed that way.']);
        }
    }
}
