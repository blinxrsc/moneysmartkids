<?php

namespace App\Http\Controllers\Centre;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\LicenceFee;
use App\Services\LicenceFeeService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** FR-001 (licensee side): view centre, licence period, status, package, royalty split; pay licence fees. */
class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $centres = $request->user()->ownedCentres()->with(['package', 'owner'])->orderBy('name')->get();
        $centre = $centres->firstWhere('id', $request->integer('centre')) ?? $centres->first();

        $live = $centre ? \App\Models\LiveSession::whereHas('centres', fn ($q) => $q->where('centres.id', $centre->id))->where('status', 'scheduled')->where('starts_at', '>=', now())
            ->with(['module:id,title,emoji,sequence', 'trainer:id,name'])->orderBy('starts_at')->limit(6)->get()
            ->map(fn ($s) => [...$s->toUi(false), 'students' => $s->attendees()->whereHas('cohort', fn ($c) => $c->where('centre_id', $centre->id))->whereIn('status', ['invited'])->count()]) : [];

        return Inertia::render('Centre/Dashboard', [
            'liveClasses' => $live,
            'centres' => $centres->map->only(['id', 'code', 'name']),
            'centre' => $centre ? [
                ...$centre->summary(),
                'company_name' => $centre->company_name,
                'ssm_number' => $centre->ssm_number,
                'address' => $centre->address,
                'package_detail' => $centre->package?->only(['name', 'duration_months', 'max_students', 'description', 'features']),
                'paying_students' => $centre->students()->with(['subscription', 'parent.subscription'])->get()->filter->hasAccess()->count(),
            ] : null,
            'fees' => $centre ? $centre->licenceFees()->latest()->get()->map->toUi() : [],
            'cohorts' => $centre ? $centre->cohorts()->withCount(['teachers', 'students'])->orderByDesc('intake_month')->limit(6)->get()
                ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'teachers_count' => $c->teachers_count, 'students_count' => $c->students_count, 'capacity' => $c->capacity]) : [],
        ]);
    }

    public function pay(Request $request, LicenceFee $fee, LicenceFeeService $fees)
    {
        abort_unless($fee->centre->owner_id === $request->user()->id, 404);

        return Inertia::location($fees->checkout($fee, $request->user()));
    }
}
