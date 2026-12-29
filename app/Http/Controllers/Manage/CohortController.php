<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\LearningModule;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** Cohorts: one per centre, intake month and age group (rolling monthly intake). */
class CohortController extends Controller
{
    private function own(Request $request, Cohort $cohort): Cohort
    {
        abort_unless($request->user()->canManageCentre($cohort->centre_id), 404);

        return $cohort;
    }

    public function index(Request $request)
    {
        $ids = $request->user()->manageableCentreIds();
        $centreId = $request->integer('centre') ?: null;
        $cohorts = Cohort::with(['centre:id,code,name', 'teachers:id,name'])->withCount('students')
            ->when($ids !== null, fn ($q) => $q->whereIn('centre_id', $ids))
            ->when($centreId, fn ($q) => $q->where('centre_id', $centreId))
            ->orderByDesc('intake_month')->orderBy('age_group')->get();
        $centres = Centre::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'code', 'name']);

        return Inertia::render('Manage/Cohorts', [
            'cohorts' => $cohorts->map(fn (Cohort $c) => [
                'id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'age_group' => $c->age_group, 'capacity' => $c->capacity, 'notes' => $c->notes, 'students_count' => $c->students_count,
                'intake_month' => $c->intake_month->format('Y-m'), 'starts_on' => $c->starts_on?->toDateString(), 'journey_open' => $c->journey_open,
                'centre' => $c->centre->only(['id', 'code', 'name']),
                'teachers' => $c->teachers->map(fn ($t) => ['id' => $t->id, 'name' => $t->name, 'role' => $t->pivot->role]),
            ]),
            'centres' => $centres,
            'teachers' => User::where('role', User::TEACHER)->where('is_active', true)->whereIn('centre_id', $centres->pluck('id'))->orderBy('name')->get(['id', 'name', 'centre_id']),
            'tiers' => LearningModule::TIERS,
            'filterCentre' => $centreId,
        ]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        abort_unless($request->user()->canManageCentre((int) $data['centre_id']), 403);
        $centre = Centre::findOrFail($data['centre_id']);
        $month = Carbon::parse($data['intake_month'].'-01')->startOfMonth();
        if (Cohort::where('centre_id', $centre->id)->whereDate('intake_month', $month)->where('age_group', $data['age_group'])->exists()) {
            return back()->withErrors(['intake_month' => 'This centre already has a cohort for that month and age group.']);
        }
        $cohort = $centre->cohorts()->create([
            'name' => ($data['name'] ?? null) ?: Cohort::defaultName($centre, $month->toDateString(), $data['age_group']),
            'intake_month' => $month,
            'age_group' => $data['age_group'],
            'capacity' => $data['capacity'] ?? null,
            'status' => $data['status'],
            'notes' => $data['notes'] ?? null,
            'starts_on' => $data['starts_on'] ?? null,
        ]);
        $this->syncTeachers($cohort, $data);
        AuditLog::record('cohort.created', $cohort, ['centre' => $centre->code, 'name' => $cohort->name]);

        return back()->with('success', "Cohort \"{$cohort->name}\" created.");
    }

    public function update(Request $request, Cohort $cohort)
    {
        $this->own($request, $cohort);
        $data = $this->validated($request, $cohort);
        $month = Carbon::parse($data['intake_month'].'-01')->startOfMonth();
        $clash = Cohort::where('centre_id', $cohort->centre_id)->whereDate('intake_month', $month)->where('age_group', $data['age_group'])->whereKeyNot($cohort->id)->exists();
        if ($clash) {
            return back()->withErrors(['intake_month' => 'This centre already has a cohort for that month and age group.']);
        }
        $cohort->fill([
            'name' => ($data['name'] ?? null) ?: Cohort::defaultName($cohort->centre, $month->toDateString(), $data['age_group']),
            'intake_month' => $month, 'age_group' => $data['age_group'], 'capacity' => $data['capacity'] ?? null,
            'status' => $data['status'], 'notes' => $data['notes'] ?? null, 'starts_on' => $data['starts_on'] ?? null,
        ]);
        $changes = collect($cohort->getDirty())->except('updated_at')->all();
        $cohort->save();
        $this->syncTeachers($cohort, $data);
        AuditLog::record('cohort.updated', $cohort, $changes);

        return back()->with('success', 'Cohort saved.');
    }

    public function destroy(Request $request, Cohort $cohort)
    {
        $this->own($request, $cohort);
        AuditLog::record('cohort.deleted', $cohort, ['name' => $cohort->name]);
        $cohort->delete();

        return back()->with('success', 'Cohort deleted.');
    }

    private function validated(Request $request, ?Cohort $cohort = null): array
    {
        return $request->validate([
            'centre_id' => $cohort ? 'nullable' : ['required', 'integer', Rule::exists('centres', 'id')],
            'name' => 'nullable|string|max:120',
            'intake_month' => 'required|date_format:Y-m',
            'starts_on' => 'nullable|date|after_or_equal:'.$request->input('intake_month', '2000-01').'-01|before:'.Carbon::parse(($request->input('intake_month') ?: '2000-01').'-01')->addMonth()->toDateString(),
            'age_group' => ['required', Rule::in(array_keys(LearningModule::TIERS))],
            'capacity' => 'nullable|integer|min:1|max:500',
            'status' => ['required', Rule::in(Cohort::STATUSES)],
            'notes' => 'nullable|string|max:1000',
            'teacher_ids' => 'array',
            'teacher_ids.*' => 'integer',
            'lead_teacher_id' => 'nullable|integer',
        ]);
    }

    /** Only active teachers of the same centre can be attached. */
    private function syncTeachers(Cohort $cohort, array $data): void
    {
        $allowed = User::where('role', User::TEACHER)->where('centre_id', $cohort->centre_id)->pluck('id')->all();
        $ids = array_values(array_intersect(array_map('intval', $data['teacher_ids'] ?? []), $allowed));
        $lead = (int) ($data['lead_teacher_id'] ?? 0);
        $cohort->teachers()->sync(collect($ids)->mapWithKeys(fn ($id) => [$id => ['role' => $id === $lead ? 'lead' : 'assistant']])->all());
    }
}
