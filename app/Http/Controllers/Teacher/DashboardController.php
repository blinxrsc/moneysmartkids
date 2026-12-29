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

        return Inertia::render('Teacher/Dashboard', [
            'centre' => $user->centre?->only(['code', 'name', 'city', 'state']),
            'cohorts' => $user->cohorts->sortByDesc('intake_month')->values()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'role' => $c->pivot->role, 'capacity' => $c->capacity,
                'now' => $this->now($journey->forCohort($c), $journey),
                'students' => $c->students->sortBy('name')->values()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'avatar' => $s->avatar, 'age' => $s->age, 'parent' => $s->parent?->name, 'phone' => $s->parent?->phone, 'has_access' => $s->hasAccess()]),
            ]),
            'weeks' => \App\Models\LearningModule::WEEKS,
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
