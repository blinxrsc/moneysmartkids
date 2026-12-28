<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** A teacher's home: their centre, cohorts and assigned learning modules. Fuller tools come in later modules. */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user()->load(['centre', 'cohorts.students.parent:id,name,phone', 'cohorts.students.subscription', 'teachingModules']);

        return Inertia::render('Teacher/Dashboard', [
            'centre' => $user->centre?->only(['code', 'name', 'city', 'state']),
            'cohorts' => $user->cohorts->sortByDesc('intake_month')->values()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'role' => $c->pivot->role, 'capacity' => $c->capacity,
                'students' => $c->students->sortBy('name')->values()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'avatar' => $s->avatar, 'age' => $s->age, 'parent' => $s->parent?->name, 'phone' => $s->parent?->phone, 'has_access' => $s->hasAccess()]),
            ]),
            'modules' => $user->teachingModules->sortBy('number')->values()->map->only(['id', 'number', 'title', 'emoji', 'summary']),
        ]);
    }
}
