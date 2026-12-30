<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One child's copy of a module's home action and where it is in the URS FR-016 workflow. */
class HomeActionAssignment extends Model
{
    protected $guarded = [];

    protected $casts = [
        'action' => 'array', 'checklist_state' => 'array', 'due_on' => 'date',
        'started_at' => 'datetime', 'submitted_at' => 'datetime', 'parent_verified_at' => 'datetime',
        'teacher_reviewed_at' => 'datetime', 'completed_at' => 'datetime', 'evidence_deleted_at' => 'datetime',
    ];

    public const LABELS = [
        'assigned' => 'Assigned', 'in_progress' => 'In progress', 'submitted' => 'Submitted',
        'parent_verified' => 'Parent verified', 'completed' => 'Completed',
    ];

    public function child(): BelongsTo
    {
        return $this->belongsTo(Child::class);
    }

    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningModule::class, 'learning_module_id');
    }

    public function isOverdue(): bool
    {
        return $this->due_on && ! $this->submitted_at && $this->due_on->copy()->endOfDay()->isPast() && $this->status !== 'completed';
    }

    /** The URS steps with when each happened (null = not yet; skipped = not needed). */
    public function timeline(): array
    {
        $teacher = ($this->action['verification'] ?? 'parent') === 'parent_teacher';

        return array_values(array_filter([
            ['key' => 'assigned', 'label' => 'Assigned', 'at' => $this->created_at?->toIso8601String()],
            ['key' => 'in_progress', 'label' => 'In progress', 'at' => $this->started_at?->toIso8601String()],
            ['key' => 'submitted', 'label' => 'Submitted', 'at' => $this->submitted_at?->toIso8601String()],
            ['key' => 'parent_verified', 'label' => 'Parent verified', 'at' => $this->parent_verified_at?->toIso8601String()],
            $teacher ? ['key' => 'teacher_reviewed', 'label' => 'Teacher reviewed', 'at' => $this->teacher_reviewed_at?->toIso8601String(),
                'skipped' => $this->completed_at && ! $this->teacher_reviewed_at] : null,
            ['key' => 'completed', 'label' => 'Completed', 'at' => $this->completed_at?->toIso8601String()],
        ]));
    }

    /** @param  bool  $withEvidence  include the photo link (adults only; the route checks access again) */
    public function toUi(bool $withEvidence = false): array
    {
        $a = $this->action;
        $items = $a['checklist'] ?? [];

        return [
            'id' => $this->id, 'module' => $this->module?->only(['id', 'title', 'emoji']),
            'title' => $a['title'] ?? '', 'objective' => $a['objective'] ?? null, 'instructions' => $a['instructions'] ?? null,
            'week' => $a['week'] ?? 2, 'evidence' => $a['evidence'] ?? 'none', 'verification' => $a['verification'] ?? 'parent', 'points' => $a['points'] ?? 0,
            'checklist' => array_map(fn ($t, $i) => ['text' => $t, 'done' => (bool) (($this->checklist_state ?? [])[$i] ?? false)], $items, array_keys($items)),
            'status' => $this->status, 'status_label' => self::LABELS[$this->status] ?? $this->status,
            'due_on' => $this->due_on?->toDateString(), 'overdue' => $this->isOverdue(),
            'late' => $this->submitted_at && $this->due_on && $this->submitted_at->gt($this->due_on->copy()->endOfDay()),
            'note' => $this->note, 'has_photo' => (bool) $this->evidence_path,
            'photo_url' => $withEvidence && $this->evidence_path ? route('home-actions.evidence', $this->id) : null,
            'photo_deleted' => (bool) $this->evidence_deleted_at,
            'returned_by' => $this->returned_by, 'return_comment' => $this->return_comment, 'teacher_comment' => $this->teacher_comment,
            'points_awarded' => $this->points_awarded, 'timeline' => $this->timeline(),
            'child' => $this->relationLoaded('child') ? $this->child?->only(['id', 'name', 'avatar']) : null,
        ];
    }
}
