<?php

namespace App\Http\Controllers\Kid;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Models\LearningModule;
use App\Models\ModuleProgress;
use App\Services\JourneyService;
use App\Services\PointsService;
use App\Services\StoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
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

    /**
     * Where the child is allowed to be in a module: their journey entry, or full access to a
     * module they already finished (e.g. before journeys existed). Null = not on their journey.
     */
    private function access(Child $child, LearningModule $module, JourneyService $journey): ?array
    {
        $entry = $journey->entryFor($child, $module);
        $finished = $child->progress()->where('learning_module_id', $module->id)->whereNotNull('completed_at')->exists();
        if ($finished && (! $entry || collect($entry['weeks'])->contains('open', false))) {
            $entry = ['status' => 'past', 'weeks' => collect(LearningModule::WEEKS)->map(fn ($m, $w) => ['week' => $w, ...$m, 'open' => true, 'starts_on' => null])->all(), 'starts_on' => null, 'current_week' => null];
        }

        return $entry;
    }

    private function requireWeek(Child $child, LearningModule $module, JourneyService $journey, int $week): void
    {
        abort_unless($journey->isWeekOpen($this->access($child, $module, $journey), $week), 403, 'This part of the module has not opened yet.');
    }

    public function home(Request $request, JourneyService $journey)
    {
        $child = $this->child($request)->loadMissing('cohort');
        $progress = $child->progress()->get()->keyBy('learning_module_id');
        $status = $progress->map(fn ($p) => $p->completed_at ? 'done' : 'started')->all();
        $path = $journey->forChild($child);
        $onPath = collect($path)->pluck('module.id')->filter();

        $homeActions = app(\App\Services\HomeActionService::class)->sync($child)->where('status', '!=', 'completed')->values();

        return Inertia::render('Kid/Home', [
            'liveClasses' => app(\App\Services\LiveSessionService::class)->forChildren(collect([$child->id]))->take(2)->values(),
            'homeActions' => $homeActions->map(fn ($a) => [...$a->toUi(), 'slug' => $a->module?->slug]),
            'tiers' => LearningModule::TIERS,
            'myTier' => $child->cohort?->age_group ?? $child->tierKey(),
            'journey' => JourneyService::toUi(collect($path)->filter(fn ($e) => $e['module'])->values()->all(), $status),
            'earlier' => LearningModule::whereIn('id', $progress->filter(fn ($p) => $p->completed_at)->keys())->whereNotIn('id', $onPath)->orderBy('number')
                ->get(['id', 'slug', 'title', 'emoji', 'color', 'tier', 'bonus_points']),
            'chores' => $child->chores()->whereIn('status', ['open', 'done'])->latest()->get(['id', 'title', 'bonus_points', 'status']),
            'activity' => $child->activities()->latest()->limit(5)->get(['emoji', 'message', 'created_at']),
        ]);
    }

    public function show(Request $request, LearningModule $module, JourneyService $journey)
    {
        abort_unless($module->is_published, 404);
        $child = $this->child($request)->loadMissing('cohort');
        $entry = $this->access($child, $module, $journey);
        if (! $entry) {
            return redirect()->route('kid.home')->with('success', 'That module is for another age group. Here is your journey! 🗺️');
        }
        if (! collect($entry['weeks'])->contains('open', true)) {
            $when = $entry['status'] === 'held' ? 'soon' : 'on '.Carbon::parse($entry['starts_on'])->format('j M');

            return redirect()->route('kid.home')->with('success', "{$module->emoji} {$module->title} opens {$when}. Keep saving till then! 🔒");
        }
        $module->load(['lessons' => fn ($q) => $q->where('audience', 'kid'), 'questions']);
        $p = $this->progressFor($child, $module);
        $open = fn (int $w) => $entry['weeks'][$w]['open'];

        return Inertia::render('Kid/Module', [
            'module' => [
                ...$module->only(['id', 'number', 'slug', 'title', 'emoji', 'color', 'summary', 'objectives', 'game_key', 'game_config', 'mission', 'bonus_points']),
                'lessons' => $module->lessons->filter(fn ($l) => $open($l->week))->values()->map(fn ($l) => [
                    ...$l->only(['id', 'uid', 'week', 'title', 'type', 'body', 'media']),
                    'story' => $l->type === 'interactive' && $l->story ? \App\Support\Story::forKid($l->story) : null,
                    'storyState' => $l->type === 'interactive' && $l->story ? app(StoryService::class)->state(app(StoryService::class)->progress($child, $l), $l->story) : null,
                ]),
                'questions' => $open(LearningModule::GAME_WEEK) ? $module->questions->map(fn ($q) => ['id' => $q->id, 'question' => $q->question, 'options' => $q->options]) : [],
                'mission' => $open(LearningModule::MISSION_WEEK) ? $module->mission : null,
                'game_key' => $open(LearningModule::GAME_WEEK) ? $module->game_key : null,
            ],
            'homeActions' => app(\App\Services\HomeActionService::class)->sync($child)->where('learning_module_id', $module->id)->values()->map->toUi(),
            'liveClasses' => app(\App\Services\LiveSessionService::class)->forChildren(collect([$child->id]), $module->id),
            'weeks' => array_values($entry['weeks']),
            'sequence' => $entry['sequence'] ?? null,
            'currentWeek' => $entry['current_week'],
            'storyOpen' => $open(LearningModule::MISSION_WEEK),
            'playOpen' => $open(LearningModule::GAME_WEEK),
            'progress' => [
                'lesson' => (bool) $p->lesson_done_at, 'game' => (bool) $p->game_done_at, 'game_score' => $p->game_score,
                'quiz_score' => $p->quiz_score, 'quiz_attempts' => $p->quiz_attempts, 'completed' => (bool) $p->completed_at,
                'mission_status' => $p->mission_status,
            ],
        ]);
    }

    public function lessonDone(Request $request, LearningModule $module, PointsService $points, JourneyService $journey)
    {
        $child = $this->child($request);
        $this->requireWeek($child, $module, $journey, LearningModule::MISSION_WEEK);
        // FR-014: interactive stories that are open must be finished first.
        $entry = $this->access($child, $module, $journey);
        $stories = $module->lessons()->where('audience', 'kid')->where('type', 'interactive')->get()->filter(fn ($l) => $journey->isWeekOpen($entry, $l->week));
        $done = \App\Models\StoryProgress::where('child_id', $child->id)->whereIn('lesson_uid', $stories->pluck('uid'))->whereNotNull('completed_at')->count();
        if ($done < $stories->count()) {
            return back()->with('success', 'Finish the story first! 📖');
        }
        $p = $this->progressFor($child, $module);
        $p->lesson_done_at ??= now();
        $p->save();
        $points->touchStreak($child);

        return back();
    }

    /** One step in an interactive story. Returns JSON for the story player. */
    public function storyStep(Request $request, LearningModule $module, string $uid, StoryService $stories, JourneyService $journey)
    {
        $data = $request->validate(['action' => 'required|in:next,answer,choose,restart', 'option' => 'nullable|integer|min:0|max:3']);
        $child = $this->child($request);
        $lesson = $module->lessons()->where('uid', $uid)->where('audience', 'kid')->where('type', 'interactive')->firstOrFail();
        abort_unless($lesson->story && $journey->isWeekOpen($this->access($child, $module, $journey), $lesson->week), 403, 'This story has not opened yet.');

        return response()->json($stories->step($child, $lesson, $data['action'], $data['option'] ?? null));
    }

    public function gameDone(Request $request, LearningModule $module, PointsService $points, JourneyService $journey)
    {
        $score = (int) $request->validate(['score' => 'required|integer|min:0|max:100'])['score'];
        $child = $this->child($request);
        $this->requireWeek($child, $module, $journey, LearningModule::GAME_WEEK);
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

    public function quiz(Request $request, LearningModule $module, PointsService $points, JourneyService $journey)
    {
        $answers = $request->validate(['answers' => 'required|array'])['answers'];
        $child = $this->child($request);
        $this->requireWeek($child, $module, $journey, LearningModule::GAME_WEEK);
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
