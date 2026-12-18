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

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => 'required|string|max:40',
            'age' => 'required|integer|min:5|max:13',
            'avatar' => 'required|string|in:'.implode(',', array_keys(array_filter(Child::AVATARS, fn ($p) => $p === 0))),
        ]);
        if (! $user->activeSubscription()) {
            return redirect()->route('parent.billing')->withErrors(['plan' => 'Start a plan first to add your children.']);
        }
        if ($user->children()->count() >= $user->childLimit()) {
            return back()->withErrors(['name' => "Your plan allows {$user->childLimit()} ".str('child')->plural($user->childLimit()).'. Upgrade to add more.']);
        }
        $user->children()->create([...$data, 'access_code' => Child::newAccessCode()]);

        return back()->with('success', "{$data['name']} has joined the adventure! 🎉");
    }

    public function show(Request $request, Child $child)
    {
        $this->own($request, $child);
        $progress = $child->progress()->get()->keyBy('learning_module_id');

        return Inertia::render('Parent/ChildDetail', [
            'child' => $child->summary(),
            'modules' => LearningModule::where('is_published', true)->orderBy('number')->get()->map(fn ($m) => [
                'id' => $m->id, 'number' => $m->number, 'title' => $m->title, 'emoji' => $m->emoji, 'bonus_points' => $m->bonus_points,
                'tier' => $m->tier, 'mission' => $m->mission,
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
