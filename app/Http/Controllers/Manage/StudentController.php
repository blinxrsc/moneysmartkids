<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\Child;
use App\Models\Cohort;
use App\Services\EnrolmentService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Students at a centre: HQ sees all centres, licensees only their own. Place students in cohorts. */
class StudentController extends Controller
{
    public function index(Request $request)
    {
        $ids = $request->user()->manageableCentreIds();
        $centreId = $request->integer('centre') ?: null;
        $cohortFilter = $request->query('cohort');          // cohort id, or "none" for unassigned
        $search = trim((string) $request->query('q'));

        $students = Child::with(['parent:id,name,email,phone', 'centre:id,code,name', 'cohort:id,name,status'])
            ->whereNotNull('centre_id')
            ->when($ids !== null, fn ($q) => $q->whereIn('centre_id', $ids))
            ->when($centreId, fn ($q) => $q->where('centre_id', $centreId))
            ->when($cohortFilter === 'none', fn ($q) => $q->whereNull('cohort_id'))
            ->when($cohortFilter && $cohortFilter !== 'none', fn ($q) => $q->where('cohort_id', (int) $cohortFilter))
            ->when($search !== '', function ($q) use ($search) {
                $like = '%'.mb_strtolower($search).'%';
                $q->where(fn ($w) => $w->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereHas('parent', fn ($p) => $p->whereRaw('LOWER(name) LIKE ?', [$like])->orWhereRaw('LOWER(email) LIKE ?', [$like])));
            })
            ->orderBy('cohort_id')->orderBy('name')->limit(500)->get();

        $centres = Centre::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'code', 'name']);

        return Inertia::render('Manage/Students', [
            'students' => $students->map(fn (Child $c) => [
                'id' => $c->id, 'name' => $c->name, 'avatar' => $c->avatar, 'age' => $c->age, 'dob' => $c->dob?->toDateString(),
                'gender' => $c->gender, 'age_group' => $c->tierKey(), 'created_at' => $c->created_at->toDateString(),
                'centre' => $c->centre?->only(['id', 'code', 'name']),
                'cohort' => $c->cohort?->only(['id', 'name', 'status']),
                'parent' => $c->parent?->only(['name', 'email', 'phone']),
            ]),
            'centres' => $centres,
            'cohorts' => Cohort::withCount('students')->whereIn('centre_id', $centres->pluck('id'))->whereIn('status', ['planned', 'active'])
                ->orderByDesc('intake_month')->get(['id', 'name', 'centre_id', 'age_group', 'capacity', 'status']),
            'tiers' => \App\Models\LearningModule::TIERS,
            'filters' => ['centre' => $centreId, 'cohort' => $cohortFilter, 'q' => $search],
            'unassigned' => Child::whereNotNull('centre_id')->whereNull('cohort_id')->when($ids !== null, fn ($q) => $q->whereIn('centre_id', $ids))->count(),
        ]);
    }

    public function assign(Request $request, Child $child, EnrolmentService $enrolment)
    {
        abort_unless($request->user()->canManageCentre($child->centre_id), 404);
        $cohortId = $request->validate(['cohort_id' => 'nullable|integer|exists:cohorts,id'])['cohort_id'] ?? null;
        $enrolment->assign($child, $cohortId ? Cohort::findOrFail($cohortId) : null);

        return back()->with('success', $cohortId ? "{$child->name} moved to the class." : "{$child->name} removed from the class.");
    }
}
