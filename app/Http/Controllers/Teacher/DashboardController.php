<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A teacher's home: their centre, cohorts and assigned learning modules. Fuller tools come in later modules. */
class DashboardController extends Controller
{
    public function index(Request $request, \App\Services\JourneyService $journey)
    {
        $user = $request->user()->load(['centre', 'cohorts.students.parent:id,name,phone', 'cohorts.students.subscription', 'teachingModules']);
        // URS FR-016 / FR-028: home action status per student, and what's waiting for this teacher.
        $actions = app(\App\Services\HomeActionService::class);
        $assignments = $user->cohorts->flatMap->students->unique('id')->flatMap(fn ($s) => $actions->sync($s))->each->load('child:id,name,avatar,cohort_id');
        $byChild = $assignments->groupBy('child_id');

        return Inertia::render('Teacher/Dashboard', [
            'centre' => $user->centre?->only(['code', 'name', 'city', 'state']),
            'cohorts' => $user->cohorts->sortByDesc('intake_month')->values()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'role' => $c->pivot->role, 'capacity' => $c->capacity,
                'now' => $this->now($journey->forCohort($c), $journey),
                'students' => $c->students->sortBy('name')->values()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'avatar' => $s->avatar, 'age' => $s->age, 'parent' => $s->parent?->name, 'phone' => $s->parent?->phone, 'has_access' => $s->hasAccess(),
                    'home_actions' => ($byChild[$s->id] ?? collect())->countBy('status')->all(), 'overdue' => ($byChild[$s->id] ?? collect())->filter->isOverdue()->count()]),
            ]),
            'weeks' => \App\Models\LearningModule::WEEKS,
            // Live classes this person trains, and those their cohorts' students are invited to.
            'liveClasses' => \App\Models\LiveSession::with(['module:id,title,emoji,sequence', 'centres:id,code', 'trainer:id,name'])
                ->where(fn ($q) => $q->where('trainer_id', $user->id)->orWhereHas('attendees', fn ($a) => $a->whereIn('cohort_id', $user->cohorts->pluck('id'))))
                ->where('status', '!=', 'cancelled')->where('starts_at', '>=', now()->subHours(6))->orderBy('starts_at')->limit(10)->get()
                ->map(fn ($s) => [...$s->toUi(true), 'is_trainer' => $s->trainer_id === $user->id,
                    'invited' => $s->attendees()->whereIn('status', ['invited', 'present', 'late', 'absent', 'excused'])->count(),
                    'mine' => $s->attendees()->whereIn('cohort_id', $user->cohorts->pluck('id'))->count()]),
            'reviews' => $assignments->where('status', 'parent_verified')->filter(fn ($a) => ($a->action['verification'] ?? '') === 'parent_teacher')->values()->map->toUi(true),
            'modules' => $user->teachingModules->sortBy('number')->values()->map->only(['id', 'number', 'title', 'emoji', 'summary']),
        ]);
    }

    /** What the cohort is on now, and what comes next, for the dashboard. */
    private function now(array $path, \App\Services\JourneyService $journey): array
    {
        $cur = $journey->current($path);
        $next = $journey->nextUp($path);
        $brief = fn ($e) => $e ? ['sequence' => $e['sequence'], 'title' => $e['module']?->title, 'emoji' => $e['module']?->emoji, 'starts_on' => $e['starts_on'], 'week' => $e['current_week']] : null;

        return ['current' => $cur && $cur['module'] ? $brief($cur) : null, 'next' => $brief($next), 'gap' => $cur && ! $cur['module'] ? $cur['sequence'] : null];
    }
}
