<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\LearningModule;
use App\Models\ModuleVersion;
use App\Models\User;
use App\Support\ModuleContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * URS FR-012 workflow. Content managers and HQ edit a draft and send it for review; HQ
 * publishes it (or returns it with a comment). Publishing copies the draft into the live
 * module in one transaction and keeps the previous version. Only one draft is open at a time.
 */
class ModuleVersionService
{
    public function openVersion(LearningModule $module): ?ModuleVersion
    {
        return $module->versions()->whereIn('status', ModuleVersion::OPEN)->latest('number')->first();
    }

    /** Version 1 for a live module that has none yet (modules created by a seeder or before versioning). */
    public function baseline(LearningModule $module): void
    {
        if ($module->published_version_id || $module->status !== 'published' || ! $module->is_published) {
            return;
        }
        $v = $module->versions()->create([
            'number' => ($module->versions()->max('number') ?? 0) + 1, 'status' => 'published',
            'content' => ModuleContent::fromModule($module), 'change_note' => 'Starting content', 'published_at' => now(),
        ]);
        $module->update(['published_version_id' => $v->id]);
        $module->setRelation('publishedVersion', $v);
    }

    /** Start a draft from the published content (or a chosen earlier version). */
    public function startDraft(LearningModule $module, User $user, ?ModuleVersion $from = null): ModuleVersion
    {
        return DB::transaction(function () use ($module, $user, $from) {
            LearningModule::whereKey($module->id)->lockForUpdate()->first();
            if ($open = $this->openVersion($module)) {
                return $open;
            }
            $content = $from?->content ?? ($module->publishedVersion?->content ?? ModuleContent::fromModule($module));

            return $module->versions()->create([
                'number' => ($module->versions()->max('number') ?? 0) + 1, 'status' => 'draft',
                'content' => ModuleContent::clean($content), 'created_by' => $user->id,
                'change_note' => $from ? "Restored from version {$from->number}" : null,
            ]);
        });
    }

    public function save(ModuleVersion $version, array $content): ModuleVersion
    {
        $this->expect($version, ['draft']);
        $version->update(['content' => ModuleContent::clean($content)]);

        return $version;
    }

    public function submit(ModuleVersion $version, User $user, ?string $note): void
    {
        $this->expect($version, ['draft']);
        $this->mustBeReady($version);
        $version->update(['status' => 'review', 'submitted_by' => $user->id, 'submitted_at' => now(), 'change_note' => $note ?: $version->change_note, 'review_comment' => null]);
        AuditLog::record('module.submitted', $version->module, ['version' => $version->number]);
    }

    public function returnToDraft(ModuleVersion $version, User $reviewer, string $comment): void
    {
        $this->expect($version, ['review']);
        $version->update(['status' => 'draft', 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_comment' => $comment]);
        AuditLog::record('module.returned', $version->module, ['version' => $version->number, 'comment' => $comment]);
    }

    public function discard(ModuleVersion $version): void
    {
        $this->expect($version, ModuleVersion::OPEN);
        $version->update(['status' => 'discarded']);
        AuditLog::record('module.draft_discarded', $version->module, ['version' => $version->number]);
    }

    /** HQ only. Copies the version into the live module; children see it straight away. */
    public function publish(ModuleVersion $version, User $reviewer, ?string $note = null): void
    {
        $this->expect($version, ModuleVersion::OPEN);
        $this->mustBeReady($version);

        DB::transaction(function () use ($version, $reviewer, $note) {
            $module = LearningModule::whereKey($version->learning_module_id)->lockForUpdate()->firstOrFail();
            $c = ModuleContent::clean($version->content);

            $module->update([...collect($c)->only(ModuleContent::FIELDS)->all(), 'is_published' => $module->status !== 'archived', 'status' => $module->status === 'archived' ? 'archived' : 'published', 'published_version_id' => $version->id]);
            // Rows are replaced, files are not deleted: earlier versions still point to them.
            $module->lessons()->delete();
            foreach ($c['lessons'] as $i => $l) {
                $module->lessons()->create([...$l, 'sort' => $i]);
            }
            $module->questions()->delete();
            foreach ($c['questions'] as $i => $q) {
                $module->questions()->create([...$q, 'sort' => $i]);
            }

            $module->versions()->where('status', 'published')->whereKeyNot($version->id)->update(['status' => 'superseded']);
            $version->update([
                'status' => 'published', 'published_at' => now(), 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(),
                'change_note' => $note ?: $version->change_note,
                'submitted_by' => $version->submitted_by ?? $reviewer->id, 'submitted_at' => $version->submitted_at ?? now(),
            ]);
            AuditLog::record('module.published', $module, ['version' => $version->number, 'note' => $version->change_note]);
        });
    }

    public function archive(LearningModule $module): void
    {
        $module->update(['status' => 'archived', 'is_published' => false]);
        AuditLog::record('module.archived', $module);
    }

    public function unarchive(LearningModule $module): void
    {
        $live = (bool) $module->published_version_id;
        $module->update(['status' => $live ? 'published' : 'draft', 'is_published' => $live]);
        AuditLog::record('module.unarchived', $module);
    }

    private function mustBeReady(ModuleVersion $version): void
    {
        if ($problems = ModuleContent::publishProblems($version->content)) {
            throw ValidationException::withMessages(collect($problems)->mapWithKeys(fn ($m, $i) => ["content.problem_{$i}" => $m])->all());
        }
    }

    private function expect(ModuleVersion $version, array $statuses): void
    {
        if (! in_array($version->status, $statuses)) {
            throw ValidationException::withMessages(['version' => 'This version is '.strtolower(ModuleVersion::LABELS[$version->status] ?? $version->status).' and cannot be changed this way.']);
        }
    }
}
