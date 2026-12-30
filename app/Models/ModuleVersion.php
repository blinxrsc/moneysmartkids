<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One version of a module's content (URS FR-012). Draft → Review → Published; a newer
 * publish marks the previous one Superseded. Content is a full snapshot (see ModuleContent).
 */
class ModuleVersion extends Model
{
    protected $guarded = [];

    protected $casts = ['content' => 'array', 'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'published_at' => 'datetime'];

    public const OPEN = ['draft', 'review'];

    public const LABELS = ['draft' => 'Draft', 'review' => 'In review', 'published' => 'Published', 'superseded' => 'Earlier version', 'discarded' => 'Discarded'];

    public function module(): BelongsTo
    {
        return $this->belongsTo(LearningModule::class, 'learning_module_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function summary(): array
    {
        $c = $this->content;

        return [
            'id' => $this->id, 'number' => $this->number, 'status' => $this->status, 'status_label' => self::LABELS[$this->status] ?? $this->status,
            'title' => $c['title'] ?? null, 'change_note' => $this->change_note, 'review_comment' => $this->review_comment,
            'lessons' => count($c['lessons'] ?? []), 'questions' => count($c['questions'] ?? []),
            'author' => $this->author?->name, 'submitter' => $this->submitter?->name, 'reviewer' => $this->reviewer?->name,
            'created_at' => $this->created_at?->toIso8601String(), 'submitted_at' => $this->submitted_at?->toIso8601String(),
            'published_at' => $this->published_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
