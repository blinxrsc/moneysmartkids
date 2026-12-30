<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\LearningModule;
use App\Models\LiveSession;
use App\Models\User;
use App\Services\LiveSessionService;
use App\Services\StaffAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Live classes (URS FR-019, FR-021). HQ schedules; the session's trainer (and HQ) runs the register. */
class LiveSessionController extends Controller
{
    private const TZ = 'Asia/Kuala_Lumpur';

    public function __construct(private LiveSessionService $live) {}

    public function index(Request $request)
    {
        $when = $request->input('when', 'upcoming');
        $sessions = LiveSession::with(['centres:id,code,name', 'module:id,title,emoji,sequence', 'trainer:id,name'])
            ->withCount([
                'attendees as invited_count' => fn ($q) => $q->whereIn('status', ['invited', 'present', 'late', 'absent', 'excused']),
                'attendees as waitlist_count' => fn ($q) => $q->where('status', 'waitlist'),
                'attendees as present_count' => fn ($q) => $q->whereIn('status', ['present', 'late']),
            ])
            ->when($when === 'upcoming', fn ($q) => $q->where('starts_at', '>=', now()->subHours(3))->orderBy('starts_at'))
            ->when($when === 'past', fn ($q) => $q->where('starts_at', '<', now()->subHours(3))->orderByDesc('starts_at'))
            ->paginate(30)->withQueryString();

        return Inertia::render('Admin/LiveClasses', [
            'sessions' => $sessions->through(fn ($s) => [...$s->toUi(true), ...$s->only(['invited_count', 'waitlist_count', 'present_count'])]),
            'when' => $when,
            'options' => $this->options(),
        ]);
    }

    public function store(Request $request)
    {
        [$data, $start] = $this->validated($request);
        $s = LiveSession::create([...$data, 'starts_at' => $start, 'provider' => LiveSession::providerFor($data['meeting_url'] ?? null), 'created_by' => $request->user()->id]);
        $s->centres()->sync($request->input('centre_ids'));
        $this->live->syncRoster($s);
        AuditLog::record('live_session.created', $s, ['title' => $s->title]);

        return redirect()->route('live-classes.show', $s)->with('success', 'Live class scheduled. '.$s->attendees()->where('status', 'invited')->count().' children invited.');
    }

    public function update(Request $request, LiveSession $session)
    {
        abort_if($session->status !== 'scheduled', 422, 'Only scheduled classes can be changed.');
        [$data, $start] = $this->validated($request, $session);
        $timeChanged = ! $start->eq($session->starts_at);
        $session->update([...$data, 'starts_at' => $start, 'provider' => LiveSession::providerFor($data['meeting_url'] ?? null), 'reminded_at' => $timeChanged ? null : $session->reminded_at]);
        $session->centres()->sync($request->input('centre_ids'));
        $this->live->syncRoster($session);
        AuditLog::record('live_session.updated', $session, ['title' => $session->title]);

        return back()->with('success', 'Live class updated.'.($timeChanged ? ' Parents will get a new reminder before it starts.' : ''));
    }

    public function show(Request $request, LiveSession $session)
    {
        $user = $request->user();
        abort_unless($user->role === User::ADMIN || $session->trainer_id === $user->id, 403);
        $this->live->syncRoster($session);
        $session->load(['centres:id,code,name', 'module:id,title,emoji,sequence', 'trainer:id,name']);
        $roster = $session->attendees()->with(['child:id,name,avatar,parent_id,age', 'child.parent:id,name,phone', 'child.subscription', 'cohort:id,name,centre_id', 'cohort.centre:id,code'])->get()
            ->sortBy([fn ($a) => $a->status === 'waitlist' ? 1 : 0, fn ($a) => $a->child->name])->values();

        return Inertia::render('Admin/LiveClass', [
            'session' => $session->toUi(true),
            'roster' => $roster->map(fn ($a) => [
                'child_id' => $a->child_id, 'name' => $a->child->name, 'avatar' => $a->child->avatar, 'age' => $a->child->age,
                'status' => $a->status, 'marked_at' => $a->marked_at?->toIso8601String(),
                'cohort' => $a->cohort?->name, 'centre' => $a->cohort?->centre?->code,
                'parent' => $a->child->parent?->name, 'phone' => $a->child->parent?->phone,
                'has_access' => $a->child->hasAccess(),
            ]),
            'cohorts' => $session->status === 'scheduled' ? $this->live->matchingCohorts($session)->map->only(['id', 'name']) : [],
            'canEdit' => $user->role === User::ADMIN && $session->status === 'scheduled',
            'canMark' => $this->live->canMark($user, $session),
            'attendanceOpen' => now()->gte($session->starts_at->copy()->subMinutes(LiveSession::JOIN_EARLY_MINUTES)),
            'statuses' => LiveSession::ATTENDANCE,
            'options' => $this->options(),
            'backUrl' => $user->role === User::ADMIN ? route('live-classes.index') : route('teacher.dashboard'),
        ]);
    }

    public function mark(Request $request, LiveSession $session)
    {
        abort_unless($this->live->canMark($request->user(), $session), 403);
        $data = $request->validate(['child_id' => 'required|integer', 'status' => 'required|in:'.implode(',', array_keys(LiveSession::ATTENDANCE))]);
        $this->live->mark($session, $data['child_id'], $data['status'], $request->user());

        return back();
    }

    public function close(Request $request, LiveSession $session)
    {
        abort_unless($this->live->canMark($request->user(), $session), 403);
        $n = $this->live->close($session, $request->user());

        return back()->with('success', "Register closed. {$n} not marked were recorded as absent.");
    }

    public function cancel(Request $request, LiveSession $session)
    {
        abort_if($session->status !== 'scheduled', 422, 'This class is not scheduled.');
        $this->live->cancel($session, $request->validate(['reason' => 'required|string|max:200'])['reason']);

        return back()->with('success', 'Class cancelled. Parents have been emailed.');
    }

    public function addTrainer(Request $request, StaffAccountService $staff)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:150|unique:users,email']);
        [$user, $temp] = $staff->create(User::TRAINER, $data['name'], $data['email'], null);

        return back()->with('success', "{$user->name} added as a trainer.")->with('tempPassword', ['email' => $user->email, 'password' => $temp]);
    }

    /** Calendar file. Parents get it for their children's classes (with the link); staff for classes they can see. */
    public function ics(Request $request, LiveSession $session)
    {
        $user = $request->user();
        $allowed = match ($user->role) {
            User::ADMIN => true,
            User::PARENT => $session->attendees()->whereIn('status', ['invited', 'present', 'late'])->whereHas('child', fn ($q) => $q->where('parent_id', $user->id))->exists(),
            default => $session->trainer_id === $user->id,
        };
        abort_unless($allowed, 404);

        return response($this->live->ics($session, true), 200, [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="money-smart-kids-live-class-'.$session->id.'.ics"',
        ]);
    }

    private function validated(Request $request, ?LiveSession $session = null): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'age_group' => 'required|in:'.implode(',', array_keys(LearningModule::TIERS)),
            'learning_module_id' => ['nullable', 'integer', Rule::exists('learning_modules', 'id')->where('tier', $request->input('age_group'))],
            'date' => 'required|date_format:Y-m-d',
            'time' => 'required|date_format:H:i',
            'duration_minutes' => 'required|integer|between:15,180',
            'capacity' => 'required|integer|between:1,500',
            'trainer_id' => ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('role', [User::TRAINER, User::TEACHER])->where('is_active', true)],
            'meeting_url' => ['nullable', 'url:https', 'max:500'],
            'notes' => 'nullable|string|max:1000',
            'centre_ids' => 'required|array|min:1',
            'centre_ids.*' => 'integer|exists:centres,id',
        ], ['learning_module_id.exists' => 'Choose a module from the same age group.', 'meeting_url.url' => 'Paste the full https:// meeting link (e.g. https://meet.google.com/abc-defg-hij).']);
        $start = Carbon::createFromFormat('Y-m-d H:i', "{$data['date']} {$data['time']}", self::TZ)->utc();
        if (! $session && $start->isPast()) {
            throw ValidationException::withMessages(['date' => 'Choose a date and time in the future.']);
        }
        if (($c = $this->live->clashes($data['trainer_id'] ?? null, $start, $data['duration_minutes'], $session?->id))->isNotEmpty()) {
            throw ValidationException::withMessages(['trainer_id' => 'This trainer already has "'.$c->first()->title.'" at '.$this->live->when($c->first()).'.']);
        }
        unset($data['date'], $data['time'], $data['centre_ids']);

        return [$data, $start];
    }

    private function options(): array
    {
        return [
            'tiers' => LearningModule::TIERS,
            'centres' => Centre::orderBy('code')->get(['id', 'code', 'name', 'status']),
            'modules' => LearningModule::where('status', 'published')->whereNotNull('sequence')->orderBy('tier')->orderBy('sequence')->get(['id', 'title', 'emoji', 'tier', 'sequence']),
            'trainers' => User::whereIn('role', [User::TRAINER, User::TEACHER])->where('is_active', true)->orderBy('role', 'desc')->orderBy('name')->get(['id', 'name', 'role']),
            'providers' => LiveSession::PROVIDERS,
        ];
    }
}
