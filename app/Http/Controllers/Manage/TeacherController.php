<?php

namespace App\Http\Controllers\Manage;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\LearningModule;
use App\Models\User;
use App\Services\StaffAccountService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** FR-002: HQ and licensees add, edit, disable teachers and assign them to cohorts and learning content. */
class TeacherController extends Controller
{
    private function scope(Request $request)
    {
        $ids = $request->user()->manageableCentreIds();
        $q = User::where('role', User::TEACHER);

        return $ids === null ? $q : $q->whereIn('centre_id', $ids);
    }

    private function own(Request $request, User $teacher): User
    {
        abort_unless($teacher->role === User::TEACHER && $request->user()->canManageCentre($teacher->centre_id), 404);

        return $teacher;
    }

    private function centres(Request $request)
    {
        $ids = $request->user()->manageableCentreIds();

        return Centre::when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get(['id', 'code', 'name']);
    }

    public function index(Request $request)
    {
        $centreId = $request->integer('centre') ?: null;
        $teachers = $this->scope($request)->with(['centre:id,code,name', 'cohorts:id,name,centre_id', 'teachingModules:id,number,title'])
            ->when($centreId, fn ($q) => $q->where('centre_id', $centreId))
            ->orderByDesc('is_active')->orderBy('name')->get();
        $centreIds = $this->centres($request)->pluck('id');

        return Inertia::render('Manage/Teachers', [
            'teachers' => $teachers->map(fn (User $t) => [
                'id' => $t->id, 'name' => $t->name, 'email' => $t->email, 'phone' => $t->phone, 'is_active' => $t->is_active,
                'last_login_at' => $t->last_login_at?->toIso8601String(),
                'centre' => $t->centre?->only(['id', 'code', 'name']),
                'cohort_ids' => $t->cohorts->pluck('id'),
                'module_ids' => $t->teachingModules->pluck('id'),
            ]),
            'centres' => $this->centres($request),
            'cohorts' => Cohort::whereIn('centre_id', $centreIds)->orderByDesc('intake_month')->get(['id', 'name', 'centre_id', 'status']),
            'modules' => LearningModule::orderBy('number')->get(['id', 'number', 'title', 'emoji']),
            'filterCentre' => $centreId,
        ]);
    }

    public function store(Request $request, StaffAccountService $staff)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:150|unique:users,email',
            'phone' => 'nullable|string|max:30',
            'centre_id' => ['required', 'integer', Rule::exists('centres', 'id')],
        ]);
        abort_unless($request->user()->canManageCentre((int) $data['centre_id']), 403);
        [$teacher, $temp] = $staff->create(User::TEACHER, $data['name'], $data['email'], $data['phone'] ?? null, (int) $data['centre_id']);

        return back()->with('success', "{$teacher->name} added as a teacher.")
            ->with('tempPassword', ['email' => $teacher->email, 'password' => $temp]);
    }

    public function update(Request $request, User $teacher)
    {
        $this->own($request, $teacher);
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:150', Rule::unique('users', 'email')->ignore($teacher->id)],
            'phone' => 'nullable|string|max:30',
            'centre_id' => ['required', 'integer', Rule::exists('centres', 'id')],
        ]);
        abort_unless($request->user()->canManageCentre((int) $data['centre_id']), 403);
        $data['email'] = strtolower($data['email']);
        if ((int) $data['centre_id'] !== $teacher->centre_id) {
            $teacher->cohorts()->detach();   // cohorts belong to the old centre
        }
        $teacher->fill($data);
        $changes = $teacher->getDirty();
        $teacher->save();
        AuditLog::record('teacher.updated', $teacher, $changes);

        return back()->with('success', 'Teacher saved.');
    }

    public function toggle(Request $request, User $teacher)
    {
        $this->own($request, $teacher);
        $teacher->update(['is_active' => ! $teacher->is_active]);
        AuditLog::record($teacher->is_active ? 'teacher.enabled' : 'teacher.disabled', $teacher);

        return back()->with('success', $teacher->is_active ? "{$teacher->name} can log in again." : "{$teacher->name} is disabled and can no longer log in.");
    }

    public function resetPassword(Request $request, User $teacher, StaffAccountService $staff)
    {
        $this->own($request, $teacher);

        return back()->with('tempPassword', ['email' => $teacher->email, 'password' => $staff->resetPassword($teacher)]);
    }

    /** Assign to cohorts (same centre only) and to learning modules. */
    public function assign(Request $request, User $teacher)
    {
        $this->own($request, $teacher);
        $data = $request->validate([
            'cohort_ids' => 'array',
            'cohort_ids.*' => ['integer', Rule::exists('cohorts', 'id')->where('centre_id', $teacher->centre_id)],
            'module_ids' => 'array',
            'module_ids.*' => 'integer|exists:learning_modules,id',
        ]);
        $teacher->cohorts()->sync($data['cohort_ids'] ?? []);
        $teacher->teachingModules()->sync($data['module_ids'] ?? []);
        AuditLog::record('teacher.assigned', $teacher, ['cohorts' => $data['cohort_ids'] ?? [], 'modules' => $data['module_ids'] ?? []]);

        return back()->with('success', "{$teacher->name}'s assignments saved.");
    }
}
