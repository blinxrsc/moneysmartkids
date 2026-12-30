<?php

namespace App\Services;

use App\Models\Child;
use App\Models\Lesson;
use App\Models\StoryProgress;
use App\Support\Story;
use Illuminate\Validation\ValidationException;

/**
 * Plays an interactive story for a child (URS FR-014): saves the place after every step so it
 * can be resumed, lets the child retry a question, and scores it automatically. The server
 * decides every move, so a child can't skip ahead or fake a score.
 *
 * Score = questions answered right first time ÷ questions met on the path, as a percentage.
 * A question unlocks "continue" once answered correctly, or after two wrong tries.
 */
class StoryService
{
    public const REVEAL_AFTER = 2;

    public function progress(Child $child, Lesson $lesson): StoryProgress
    {
        $p = StoryProgress::firstOrNew(['child_id' => $child->id, 'lesson_uid' => $lesson->uid], ['learning_module_id' => $lesson->learning_module_id]);
        if (! $p->exists || ! Story::scene($lesson->story, $p->scene_id)) {
            // New, or the story was changed in a new version and the saved scene is gone: start again.
            $p->fill(['scene_id' => $lesson->story['start'] ?? null, 'path' => [$lesson->story['start'] ?? null], 'answers' => [], 'choices' => [], 'ending_id' => null]);
            $p->save();
        }

        return $p;
    }

    /**
     * @param  'next'|'answer'|'choose'|'restart'  $action
     * @return array{state: array, feedback?: array}
     */
    public function step(Child $child, Lesson $lesson, string $action, ?int $option = null): array
    {
        $story = $lesson->story;
        $p = $this->progress($child, $lesson);
        $scene = Story::scene($story, $p->scene_id);
        $answers = $p->answers ?? [];
        $feedback = null;

        switch ($action) {
            case 'restart':
                $p->fill(['scene_id' => $story['start'], 'path' => [$story['start']], 'answers' => [], 'choices' => [], 'ending_id' => null, 'score' => null, 'plays' => $p->plays + 1]);
                break;

            case 'answer':
                $this->expect($scene, 'question');
                $opt = $scene['options'][$option] ?? null;
                if (! $opt) {
                    throw ValidationException::withMessages(['option' => 'Choose one of the answers.']);
                }
                $a = $answers[$scene['id']] ?? ['attempts' => 0, 'correct' => false, 'first_try' => false];
                if (! $a['correct']) {
                    $a['attempts']++;
                    $a['correct'] = (bool) $opt['correct'];
                    $a['first_try'] = $a['correct'] && $a['attempts'] === 1;
                }
                $answers[$scene['id']] = $a;
                $p->answers = $answers;
                $feedback = [
                    'correct' => (bool) $opt['correct'], 'text' => $opt['feedback'] ?: ($opt['correct'] ? 'That\'s right! 🎉' : 'Not quite. Try again!'),
                    // After two wrong tries, show the right answer so nobody gets stuck.
                    'reveal' => ! $a['correct'] && $a['attempts'] >= self::REVEAL_AFTER ? array_keys(array_filter(array_column($scene['options'], 'correct'))) : null,
                ];
                break;

            case 'choose':
                $this->expect($scene, 'choice');
                $choice = $scene['choices'][$option] ?? null;
                if (! $choice || ! Story::scene($story, $choice['next'] ?? null)) {
                    throw ValidationException::withMessages(['option' => 'Choose one of the options.']);
                }
                $p->choices = [...($p->choices ?? []), $scene['id'] => $option];
                $feedback = $choice['feedback'] ? ['text' => $choice['feedback']] : null;
                $this->moveTo($p, $story, $choice['next']);
                break;

            case 'next':
                if (! $scene || ! in_array($scene['kind'], ['narration', 'question'])) {
                    throw ValidationException::withMessages(['action' => 'Pick an option to carry on.']);
                }
                if ($scene['kind'] === 'question') {
                    $a = $answers[$scene['id']] ?? null;
                    if (! $a || (! $a['correct'] && $a['attempts'] < self::REVEAL_AFTER)) {
                        throw ValidationException::withMessages(['action' => 'Answer the question first.']);
                    }
                }
                $this->moveTo($p, $story, $scene['next'] ?? null);
                break;
        }
        $p->save();

        return ['state' => $this->state($p, $story), 'feedback' => $feedback];
    }

    private function moveTo(StoryProgress $p, array $story, ?string $id): void
    {
        $scene = Story::scene($story, $id);
        if (! $scene) {
            throw ValidationException::withMessages(['action' => 'This part of the story isn\'t ready yet.']);
        }
        $p->scene_id = $id;
        $p->path = [...($p->path ?? []), $id];
        if ($scene['kind'] === 'end') {
            $asked = collect($p->answers ?? []);
            $score = $asked->isEmpty() ? 100 : (int) round(100 * $asked->where('first_try', true)->count() / $asked->count());
            $p->fill(['ending_id' => $id, 'score' => $score, 'best_score' => max($score, (int) $p->best_score), 'completed_at' => $p->completed_at ?? now()]);
        }
    }

    private function expect(?array $scene, string $kind): void
    {
        if (($scene['kind'] ?? null) !== $kind) {
            throw ValidationException::withMessages(['action' => 'That doesn\'t fit this part of the story.']);
        }
    }

    public function state(StoryProgress $p, array $story): array
    {
        $scene = Story::scene($story, $p->scene_id);
        $a = $scene ? ($p->answers[$scene['id']] ?? null) : null;

        return [
            'scene_id' => $p->scene_id,
            'path' => $p->path ?? [],
            'answered' => $a ? ['correct' => $a['correct'], 'attempts' => $a['attempts'], 'can_continue' => $a['correct'] || $a['attempts'] >= self::REVEAL_AFTER] : null,
            'ended' => (bool) $p->ending_id && $p->scene_id === $p->ending_id,
            'score' => $p->score, 'best_score' => $p->best_score,
            'completed' => (bool) $p->completed_at, 'plays' => $p->plays,
        ];
    }
}
