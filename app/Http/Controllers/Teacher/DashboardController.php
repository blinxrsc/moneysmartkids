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
        $user = $request->user()->load(['centre', 'cohorts', 'teachingModules']);

        return Inertia::render('Teacher/Dashboard', [
            'centre' => $user->centre?->only(['code', 'name', 'city', 'state']),
            'cohorts' => $user->cohorts->sortByDesc('intake_month')->values()->map(fn ($c) => [
                'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'role' => $c->pivot->role, 'capacity' => $c->capacity,
            ]),
            'modules' => $user->teachingModules->sortBy('number')->values()->map->only(['id', 'number', 'title', 'emoji', 'summary']),
        ]);
    }
}
