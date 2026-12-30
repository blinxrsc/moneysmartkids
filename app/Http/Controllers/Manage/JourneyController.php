<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Cohort;
use App\Models\CohortModuleOverride;
use App\Models\LearningModule;
use App\Models\Lesson;
use App\Models\User;
use App\Services\JourneyService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * A cohort's learning journey (URS FR-009, FR-010). HQ, the centre's licensee and the
 * cohort's teachers can see it; teachers get each module's teacher materials a few days
 * before it starts. Only HQ can override the schedule.
 */
class JourneyController extends Controller
{
    public function show(Request $request, Cohort $cohort, JourneyService $journey)
    {
        $user = $request->user();
        $this->canView($user, $cohort);
        $cohort->load(['centre:id,code,name', 'teachers:id,name']);
        $path = $journey->forCohort($cohort);
        $ids = collect($path)->pluck('module.id')->filter();
        $lessons = Lesson::whereIn('learning_module_id', $ids)->orderBy('week')->orderBy('sort')->get()->groupBy('learning_module_id');
        $questions = \App\Models\QuizQuestion::whereIn('learning_module_id', $ids)->selectRaw('learning_module_id, COUNT(*) as n')->groupBy('learning_module_id')->pluck('n', 'learning_module_id');

        $entries = array_map(function ($e) use ($lessons, $questions) {
            $m = $e['module'];
            $list = $m ? ($lessons[$m->id] ?? collect()) : collect();

            return [
                ...JourneyService::toUi([$e])[0],
                'materials' => $e['teacher_open'] ? $list->whereIn('audience', ['teacher', 'parent'])->values()->map->only(['id', 'week', 'audience', 'title', 'type', 'body', 'media']) : [],
                'materials_count' => $list->whereIn('audience', ['teacher', 'parent'])->count(),
                'content' => $m ? [
                    'kid_lessons' => collect([1, 2, 3, 4])->mapWithKeys(fn ($w) => [$w => $list->where('audience', 'kid')->where('week', $w)->count()]),
                    'has_mission' => filled($m->mission), 'has_game' => filled($m->game_key), 'questions' => (int) ($questions[$m->id] ?? 0),
                ] : null,
            ];
        }, $path);

        return Inertia::render('Manage/Journey', [
            'cohort' => [
                'id' => $cohort->id, 'name' => $cohort->name, 'age_group' => $cohort->age_group, 'status' => $cohort->status,
                'starts_on' => $cohort->journeyStart()->toDateString(), 'journey_open' => (bool) $cohort->journey_open,
                'centre' => $cohort->centre?->only(['code', 'name']), 'teachers' => $cohort->teachers->pluck('name'),
                'students_count' => $cohort->students()->count(),
            ],
            'tier' => LearningModule::TIERS[$cohort->age_group] ?? null,
            'journey' => $entries,
            'current' => $journey->current($path) ? $journey->current($path)['sequence'] : null,
            'canOverride' => $user->role === User::ADMIN,
            'previewDays' => \App\Models\Setting::get('teacher_preview_days'),
            'backUrl' => $user->role === User::TEACHER ? route('teacher.dashboard') : route('manage.cohorts.index'),
        ]);
    }

    /** HQ: move, hold or open one module for this cohort. */
    public function override(Request $request, Cohort $cohort, LearningModule $module)
    {
        abort_unless($module->tier === $cohort->age_group && $module->sequence, 422, 'That module is not on this cohort\'s journey.');
        $data = $request->validate([
            'starts_on' => 'nullable|date',
            'shift_following' => 'boolean',
            'held' => 'boolean',
            'open_all' => 'boolean',
            'note' => 'nullable|string|max:250',
        ]);
        if (($data['held'] ?? false) && ($data['open_all'] ?? false)) {
            return back()->withErrors(['held' => 'A module can be on hold or open early, not both.']);
        }
        $o = CohortModuleOverride::updateOrCreate(['cohort_id' => $cohort->id, 'learning_module_id' => $module->id], [
            'starts_on' => $data['starts_on'] ?? null, 'shift_following' => $data['shift_following'] ?? true,
            'held' => $data['held'] ?? false, 'open_all' => $data['open_all'] ?? false, 'note' => $data['note'] ?? null,
            'set_by' => $request->user()->id,
        ]);
        AuditLog::record('journey.override', $cohort, ['module' => $module->title, ...$o->only(['starts_on', 'shift_following', 'held', 'open_all', 'note'])]);

        return back()->with('success', "Schedule for {$module->title} updated.");
    }

    public function reset(Request $request, Cohort $cohort, LearningModule $module)
    {
        CohortModuleOverride::where('cohort_id', $cohort->id)->where('learning_module_id', $module->id)->delete();
        AuditLog::record('journey.override_removed', $cohort, ['module' => $module->title]);

        return back()->with('success', "{$module->title} is back on the normal schedule.");
    }

    /** HQ: release every module to this cohort now, or go back to the schedule. */
    public function openAll(Request $request, Cohort $cohort)
    {
        $open = $request->validate(['open' => 'required|boolean'])['open'];
        $cohort->update(['journey_open' => $open]);
        AuditLog::record($open ? 'journey.opened_all' : 'journey.scheduled', $cohort);

        return back()->with('success', $open ? 'All modules are open for this cohort.' : 'This cohort is back on its monthly schedule.');
    }

    private function canView(User $user, Cohort $cohort): void
    {
        $ok = match ($user->role) {
            User::ADMIN => true,
            User::LICENSEE => $user->canManageCentre($cohort->centre_id),
            User::TEACHER, User::TRAINER => $cohort->teachers()->whereKey($user->id)->exists(),
            default => false,
        };
        abort_unless($ok, 403);
    }
}
