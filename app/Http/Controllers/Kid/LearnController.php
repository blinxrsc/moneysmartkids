<?php

namespace App\Http\Controllers\Kid;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Models\LearningModule;
use App\Models\ModuleProgress;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class LearnController extends Controller
{
    private function child(Request $request): Child
    {
        return $request->attributes->get('child');
    }

    private function progressFor(Child $child, LearningModule $module): ModuleProgress
    {
        return ModuleProgress::firstOrCreate(['child_id' => $child->id, 'learning_module_id' => $module->id]);
    }

    public function home(Request $request)
    {
        $child = $this->child($request);
        $progress = $child->progress()->get()->keyBy('learning_module_id');

        return Inertia::render('Kid/Home', [
            'tiers' => LearningModule::TIERS,
            'myTier' => $child->tierKey(),
            'modules' => LearningModule::where('is_published', true)->orderBy('number')->get()->map(fn ($m) => [
                'id' => $m->id, 'number' => $m->number, 'slug' => $m->slug, 'title' => $m->title, 'emoji' => $m->emoji, 'color' => $m->color,
                'tier' => $m->tier, 'summary' => $m->summary, 'bonus_points' => $m->bonus_points,
                'recommended' => $child->age >= $m->age_min && $child->age <= $m->age_max,
                'status' => ($p = $progress->get($m->id)) ? ($p->completed_at ? 'done' : 'started') : 'new',
            ]),
            'chores' => $child->chores()->whereIn('status', ['open', 'done'])->latest()->get(['id', 'title', 'bonus_points', 'status']),
            'activity' => $child->activities()->latest()->limit(5)->get(['emoji', 'message', 'created_at']),
        ]);
    }

    public function show(Request $request, LearningModule $module)
    {
        abort_unless($module->is_published, 404);
        $child = $this->child($request);
        $module->load(['lessons', 'questions']);
        $p = $this->progressFor($child, $module);

        return Inertia::render('Kid/Module', [
            'module' => [
                ...$module->only(['id', 'number', 'slug', 'title', 'emoji', 'color', 'summary', 'objectives', 'game_key', 'game_config', 'mission', 'bonus_points']),
                'lessons' => $module->lessons->map->only(['id', 'title', 'type', 'body', 'media']),
                'questions' => $module->questions->map(fn ($q) => ['id' => $q->id, 'question' => $q->question, 'options' => $q->options]),
            ],
            'progress' => [
                'lesson' => (bool) $p->lesson_done_at, 'game' => (bool) $p->game_done_at, 'game_score' => $p->game_score,
                'quiz_score' => $p->quiz_score, 'quiz_attempts' => $p->quiz_attempts, 'completed' => (bool) $p->completed_at,
                'mission_status' => $p->mission_status,
            ],
        ]);
    }

    public function lessonDone(Request $request, LearningModule $module, PointsService $points)
    {
        $child = $this->child($request);
        $p = $this->progressFor($child, $module);
        $p->lesson_done_at ??= now();
        $p->save();
        $points->touchStreak($child);

        return back();
    }

    public function gameDone(Request $request, LearningModule $module, PointsService $points)
    {
        $score = (int) $request->validate(['score' => 'required|integer|min:0|max:100'])['score'];
        $child = $this->child($request);
        $p = $this->progressFor($child, $module);
        $p->game_score = max($p->game_score ?? 0, $score);
        if ($score >= 50) {
            $p->game_done_at ??= now();
        }
        $p->save();
        $points->touchStreak($child);
        $this->finishIfReady($p, $points);

        return back();
    }

    public function quiz(Request $request, LearningModule $module, PointsService $points)
    {
        $answers = $request->validate(['answers' => 'required|array'])['answers'];
        $child = $this->child($request);
        $p = $this->progressFor($child, $module);
        $questions = $module->questions;
        $results = $questions->map(fn ($q) => [
            'id' => $q->id,
            'correct' => isset($answers[$q->id]) && (int) $answers[$q->id] === $q->correct_index,
            'correct_index' => $q->correct_index,
            'explanation' => $q->explanation,
        ]);
        $right = $results->where('correct', true)->count();
        $needed = (int) ceil($questions->count() * 2 / 3);
        $p->quiz_attempts++;
        $passed = $right >= $needed;
        if ($passed && $p->quiz_score === null) {
            $p->quiz_score = $right;
            $p->perfect_first_try = $p->quiz_attempts === 1 && $right === $questions->count();
        }
        $p->save();
        $points->touchStreak($child);
        $completedNow = $passed && $this->finishIfReady($p, $points);

        return back()->with('quizResult', ['right' => $right, 'total' => $questions->count(), 'passed' => $passed, 'results' => $results])
            ->with('celebrate', $completedNow);
    }

    public function mission(Request $request, LearningModule $module)
    {
        $note = $request->validate(['note' => 'nullable|string|max:300'])['note'] ?? null;
        $p = $this->progressFor($this->child($request), $module);
        if (in_array($p->mission_status, ['none', 'rejected'])) {
            $p->update(['mission_status' => 'submitted', 'mission_note' => $note]);
        }

        return back()->with('success', 'Mission sent to your parent! 📨');
    }

    private function finishIfReady(ModuleProgress $p, PointsService $points): bool
    {
        if ($points->completeIfReady($p)) {
            session()->flash('celebrate', true);
            $earned = $p->module->bonus_points + ($p->perfect_first_try ? intdiv($p->module->bonus_points * \App\Models\Setting::get('perfect_quiz_bonus_percent'), 100) : 0);
            session()->flash('success', "Module complete! +{$earned} Bonus Points".($p->perfect_first_try ? ' (perfect quiz bonus!)' : '').' 🎉');

            return true;
        }

        return false;
    }

    public function choreDone(Request $request, \App\Models\Chore $chore)
    {
        abort_unless($chore->child_id === $this->child($request)->id, 404);
        if ($chore->status === 'open') {
            $chore->update(['status' => 'done', 'done_at' => now()]);
        }

        return back()->with('success', 'Great job! Your parent will check it. 🧹');
    }
}
