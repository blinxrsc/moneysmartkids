<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Models\Chore;
use App\Models\LearningModule;
use App\Models\ModuleProgress;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class ChildController extends Controller
{
    private function own(Request $request, Child $child): Child
    {
        abort_unless($child->parent_id === $request->user()->id, 404);

        return $child;
    }

    /** FR-004 child profile fields, shared by add and edit. */
    private function profileRules(Request $request, bool $creating): array
    {
        $min = now()->subYears(Child::MAX_AGE + 1)->addDay()->toDateString();   // at most 13 years old
        $max = now()->subYears(Child::MIN_AGE)->toDateString();                   // at least 5 years old

        return [
            'name' => 'required|string|max:40',
            'dob' => "required|date|after_or_equal:{$min}|before_or_equal:{$max}",
            'gender' => 'required|in:'.implode(',', array_keys(Child::GENDERS)),
            'avatar' => $creating ? 'required|string|in:'.implode(',', array_keys(array_filter(Child::AVATARS, fn ($p) => $p === 0))) : 'nullable',
            'centre_id' => ['required', 'integer', function ($attr, $value, $fail) {
                if (! \App\Models\Centre::openForRegistration()->whereKey($value)->exists()) {
                    $fail('Please choose a centre from the list.');
                }
            }],
            'consent' => $creating ? 'accepted' : 'nullable',
        ];
    }

    private function profileMessages(): array
    {
        return [
            'dob.after_or_equal' => 'Money Smart Kids is for children aged 5 to 13.',
            'dob.before_or_equal' => 'Money Smart Kids is for children aged 5 to 13.',
            'consent.accepted' => "Please confirm you agree to us keeping your child's details.",
        ];
    }

    public function store(Request $request, \App\Services\EnrolmentService $enrolment)
    {
        $user = $request->user();
        $data = $request->validate($this->profileRules($request, true), $this->profileMessages());
        $age = \Illuminate\Support\Carbon::parse($data['dob'])->age;
        $child = $user->children()->create([
            'name' => $data['name'],
            'dob' => $data['dob'],
            'age' => $age,
            'gender' => $data['gender'],
            'age_group' => Child::ageGroupFor($age),
            'avatar' => $data['avatar'],
            'centre_id' => $data['centre_id'],
            'access_code' => Child::newAccessCode(),
            'consented_at' => now(),
        ]);
        \App\Models\AuditLog::record('student.registered', $child, ['centre_id' => $child->centre_id, 'age_group' => $child->age_group]);
        $cohort = $enrolment->autoAssign($child);
        if ($user->centre_id === null) {
            $user->forceFill(['centre_id' => $child->centre_id])->save();
        }

        return back()->with('success', $cohort
            ? "{$child->name} has joined the {$cohort->name} class! 🎉"
            : "{$child->name} has been registered. The centre will place them in a class soon. 🎉");
    }

    public function update(Request $request, Child $child, \App\Services\EnrolmentService $enrolment)
    {
        $this->own($request, $child);
        $data = $request->validate($this->profileRules($request, false), $this->profileMessages());
        $age = \Illuminate\Support\Carbon::parse($data['dob'])->age;
        $child->fill(['name' => $data['name'], 'dob' => $data['dob'], 'age' => $age, 'gender' => $data['gender'], 'age_group' => Child::ageGroupFor($age)]);
        $movedCentre = (int) $data['centre_id'] !== $child->centre_id;
        if ($movedCentre) {
            $child->centre_id = (int) $data['centre_id'];
            $child->cohort_id = null;   // the new centre places the child in one of its own classes
        }
        $changes = collect($child->getDirty())->except('updated_at')->all();
        $child->save();
        \App\Models\AuditLog::record('student.updated', $child, $changes);
        if ($movedCentre) {
            $enrolment->autoAssign($child);
        }

        return back()->with('success', "{$child->name}'s profile saved.");
    }

    public function show(Request $request, Child $child, \App\Services\JourneyService $journey)
    {
        $this->own($request, $child);
        $progress = $child->progress()->get()->keyBy('learning_module_id');
        $path = collect($journey->forChild($child->loadMissing('cohort')))->filter(fn ($e) => $e['module']);
        $entries = $path->keyBy(fn ($e) => $e['module']->id);
        $storyLessons = \App\Models\Lesson::whereIn('learning_module_id', $entries->keys()->merge($progress->keys()))->where('audience', 'kid')->where('type', 'interactive')->get(['uid', 'title', 'learning_module_id'])->groupBy('learning_module_id');
        $storyProgress = \App\Models\StoryProgress::where('child_id', $child->id)->get()->keyBy('lesson_uid');
        $parentNotes = \App\Models\Lesson::whereIn('learning_module_id', $entries->keys())->where('audience', 'parent')->orderBy('week')->orderBy('sort')->get()->groupBy('learning_module_id');

        return Inertia::render('Parent/ChildDetail', [
            'child' => $child->summary(),
            'centres' => \App\Models\Centre::openForRegistration()->orderBy('name')->get(['id', 'name', 'city', 'state']),
            // The child's own journey, plus any other module they've started or finished.
            'modules' => LearningModule::where('is_published', true)->where(fn ($q) => $q->whereIn('id', $entries->keys())->orWhereIn('id', $progress->keys()))
                ->get()->sortBy(fn ($m) => $entries->has($m->id) ? $m->sequence : 100 + $m->number)->values()->map(fn ($m) => [
                'id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'emoji' => $m->emoji, 'bonus_points' => $m->bonus_points,
                'tier' => $m->tier, 'mission' => $m->mission, 'week_notes' => $m->week_notes,
                'stories' => ($storyLessons[$m->id] ?? collect())->map(fn ($l) => ['title' => $l->title, 'completed' => (bool) $storyProgress->get($l->uid)?->completed_at,
                    'best_score' => $storyProgress->get($l->uid)?->best_score, 'plays' => $storyProgress->get($l->uid)?->plays])->values(),
                'journey' => ($e = $entries->get($m->id)) ? ['sequence' => $e['sequence'], 'starts_on' => $e['starts_on'], 'ends_on' => $e['ends_on'], 'status' => $e['status'], 'current_week' => $e['current_week'],
                    'weeks' => array_values(array_map(fn ($w) => collect($w)->only(['week', 'title', 'mode', 'emoji', 'starts_on', 'open'])->all(), $e['weeks']))] : null,
                'parent_notes' => ($e && collect($e['weeks'])->contains('open', true)) ? ($parentNotes[$m->id] ?? collect())->filter(fn ($l) => $e['weeks'][$l->week]['open'])->values()->map->only(['id', 'week', 'title', 'type', 'body', 'media']) : [],
                'progress' => ($p = $progress->get($m->id)) ? [
                    'lesson' => (bool) $p->lesson_done_at, 'game' => (bool) $p->game_done_at, 'game_score' => $p->game_score,
                    'quiz_score' => $p->quiz_score, 'completed' => (bool) $p->completed_at, 'mission_status' => $p->mission_status,
                ] : null,
            ]),
            'chores' => $child->chores()->latest()->limit(20)->get(),
            'transactions' => $child->transactions()->latest()->limit(25)->get(['bucket', 'amount', 'type', 'description', 'created_at']),
            'locks' => $child->goalLocks()->latest()->get(),
            'redemptions' => $child->redemptions()->latest()->get()->map->toArrayForUi(),
        ]);
    }

    public function destroy(Request $request, Child $child)
    {
        $this->own($request, $child)->delete();

        return redirect()->route('parent.dashboard')->with('success', 'Child profile removed.');
    }

    public function newCode(Request $request, Child $child)
    {
        $this->own($request, $child)->update(['access_code' => Child::newAccessCode()]);

        return back()->with('success', 'New access code created.');
    }

    /** "Enter Dashboard": the parent opens the kid area on this device as the child. */
    public function play(Request $request, Child $child)
    {
        $this->own($request, $child);
        $request->session()->put('child_id', $child->id);

        return redirect()->route('kid.home');
    }

    public function addChore(Request $request, Child $child)
    {
        $this->own($request, $child);
        $data = $request->validate(['title' => 'required|string|max:80', 'bonus_points' => 'required|integer|min:5|max:50']);
        $child->chores()->create($data);

        return back()->with('success', 'Chore added.');
    }

    public function confirmChore(Request $request, Chore $chore, PointsService $points)
    {
        $this->own($request, $chore->child);
        $paid = $points->confirmChore($chore);

        return back()->with('success', $paid > 0 ? "Chore confirmed: +{$paid} BP." : 'Chore confirmed. This week\'s chore point limit is already reached.');
    }

    public function confirmMission(Request $request, ModuleProgress $progress, PointsService $points)
    {
        $this->own($request, $progress->child);
        $approve = $request->boolean('approve');
        $points->confirmMission($progress, $approve);

        return back()->with('success', $approve ? 'Mission confirmed! 🎉' : 'Mission sent back to try again.');
    }
}
