<?php

namespace App\Support;

use App\Models\LearningModule;
use App\Models\Lesson;

/**
 * The versioned part of a module (URS FR-011): everything except its place on the journey
 * (age group, month) and its identity. Drafts may be incomplete; publishProblems() lists
 * what must be fixed before a version can go live (from the Content Format Guide checklist).
 */
final class ModuleContent
{
    public const FIELDS = ['title', 'emoji', 'color', 'summary', 'objectives', 'mission', 'home_actions', 'bonus_points', 'age_min', 'age_max', 'duration_weeks',
        'thumbnail_path', 'teacher_activity', 'parent_activity', 'kid_activity', 'week_notes', 'game_key', 'game_config'];

    public const TYPES = ['story' => 'Story text', 'interactive' => 'Interactive story', 'video' => 'Video', 'image' => 'Image', 'pdf' => 'PDF'];

    public const COLORS = ['brand', 'coin', 'sky2', 'berry', 'grape'];   // the kid card palette (Kid/Home.jsx)

    /** Rules for saving a draft: types and sizes only, so work in progress can be saved. */
    public static function draftRules(): array
    {
        return [
            'content' => 'required|array',
            'content.title' => 'required|string|max:80',
            'content.emoji' => 'nullable|string|max:16',
            'content.color' => 'nullable|in:'.implode(',', self::COLORS),
            'content.summary' => 'nullable|string|max:400',
            'content.objectives' => 'nullable|array|max:8',
            'content.objectives.*' => 'nullable|string|max:200',
            'content.mission' => 'nullable|string|max:400',
            'content.bonus_points' => 'nullable|integer|min:0|max:5000',
            'content.age_min' => 'nullable|integer|min:5|max:13',
            'content.age_max' => 'nullable|integer|min:5|max:13|gte:content.age_min',
            'content.duration_weeks' => 'nullable|integer|min:1|max:8',
            'content.thumbnail_path' => 'nullable|string|max:255',
            'content.teacher_activity' => 'nullable|string|max:2000',
            'content.parent_activity' => 'nullable|string|max:2000',
            'content.kid_activity' => 'nullable|string|max:2000',
            'content.week_notes' => 'nullable|array',
            'content.week_notes.*' => 'nullable|string|max:500',
            'content.game_key' => 'required|string|in:'.implode(',', array_keys(self::games())),
            'content.game_config' => 'nullable|array',
            ...HomeAction::rules('content.home_actions'),
            'content.lessons' => 'nullable|array|max:40',
            'content.lessons.*.uid' => 'nullable|uuid',
            'content.lessons.*.story' => 'nullable|array',
            'content.lessons.*.week' => 'required|integer|between:1,4',
            'content.lessons.*.audience' => 'required|in:'.implode(',', array_keys(Lesson::AUDIENCES)),
            'content.lessons.*.title' => 'required|string|max:120',
            'content.lessons.*.type' => 'required|in:'.implode(',', array_keys(self::TYPES)),
            'content.lessons.*.body' => 'nullable|string|max:5000',
            'content.lessons.*.media_path' => ['nullable', 'string', 'max:255', 'regex:#^modules/[A-Za-z0-9/_.\-]+$#'],
            'content.lessons.*.media_url' => ['nullable', 'url:https,http', 'max:500'],
            'content.questions' => 'nullable|array|max:20',
            'content.questions.*.question' => 'required|string|max:300',
            'content.questions.*.options' => 'required|array|min:2|max:4',
            'content.questions.*.options.*' => 'required|string|max:120',
            'content.questions.*.correct_index' => 'required|integer|min:0|max:3',
            'content.questions.*.explanation' => 'nullable|string|max:300',
        ];
    }

    /** Keeps only known fields, in a stable shape. */
    public static function clean(array $c): array
    {
        $out = [];
        foreach (self::FIELDS as $f) {
            $out[$f] = $c[$f] ?? null;
        }
        $out['objectives'] = array_values(array_filter(array_map('trim', $c['objectives'] ?? []), 'strlen'));
        $out['week_notes'] = collect($c['week_notes'] ?? [])->only([1, 2, 3, 4])->map(fn ($v) => trim((string) $v))->filter()->all() ?: null;
        $out['bonus_points'] = (int) ($c['bonus_points'] ?? 0);
        $out['home_actions'] = array_values(array_map([HomeAction::class, 'clean'], $c['home_actions'] ?? []));
        // The old single mission text follows the first home action (older screens still read it).
        $out['mission'] = $out['home_actions'][0]['instructions'] ?? ($out['home_actions'] ? $out['home_actions'][0]['title'] : ($c['mission'] ?? '')) ?? '';
        $out['duration_weeks'] = (int) ($c['duration_weeks'] ?? 4);
        $out['color'] = $c['color'] ?? 'brand';
        $out['lessons'] = array_values(array_map(fn ($l) => [
            'uid' => isset($l['uid']) && \Illuminate\Support\Str::isUuid($l['uid']) ? $l['uid'] : (string) \Illuminate\Support\Str::uuid(),
            'story' => ($l['type'] ?? null) === 'interactive' ? self::cleanStory($l['story'] ?? Story::starter()) : null,
            'week' => (int) $l['week'], 'audience' => $l['audience'], 'title' => trim($l['title']), 'type' => $l['type'],
            'body' => $l['body'] ?? null, 'media_path' => $l['media_path'] ?? null, 'media_url' => ! empty($l['media_path']) ? null : ($l['media_url'] ?? null),
        ], $c['lessons'] ?? []));
        $out['questions'] = array_values(array_map(fn ($q) => [
            'question' => trim($q['question']), 'options' => array_values(array_map('trim', $q['options'])),
            'correct_index' => (int) $q['correct_index'], 'explanation' => $q['explanation'] ?? null,
        ], $c['questions'] ?? []));

        return $out;
    }

    /** Normalises flags and drops unknown keys; the shape itself is checked by Story::structureErrors(). */
    private static function cleanStory(array $story): array
    {
        $str = fn ($v) => is_scalar($v) ? trim((string) $v) : '';

        return [
            'characters' => array_values(array_map(fn ($c) => ['id' => $str($c['id'] ?? ''), 'name' => $str($c['name'] ?? ''), 'emoji' => $str($c['emoji'] ?? '')], $story['characters'] ?? [])),
            'start' => $str($story['start'] ?? ''),
            'scenes' => array_values(array_map(fn ($s) => array_filter([
                'id' => $str($s['id'] ?? ''), 'kind' => $str($s['kind'] ?? 'narration'), 'title' => $str($s['title'] ?? '') ?: null,
                'character' => $str($s['character'] ?? '') ?: null, 'text' => $str($s['text'] ?? ''), 'background' => $str($s['background'] ?? '') ?: null,
                'image_path' => $str($s['image_path'] ?? '') ?: null, 'audio_path' => $str($s['audio_path'] ?? '') ?: null,
                'next' => $str($s['next'] ?? '') ?: null,
                'outcome' => ($s['kind'] ?? null) === 'end' ? ($str($s['outcome'] ?? '') ?: 'good') : null,
                'options' => ($s['kind'] ?? null) === 'question' ? array_values(array_map(fn ($o) => ['text' => $str($o['text'] ?? ''), 'correct' => filter_var($o['correct'] ?? false, FILTER_VALIDATE_BOOL), 'feedback' => $str($o['feedback'] ?? '')], $s['options'] ?? [])) : null,
                'choices' => ($s['kind'] ?? null) === 'choice' ? array_values(array_map(fn ($c) => ['text' => $str($c['text'] ?? ''), 'feedback' => $str($c['feedback'] ?? ''), 'next' => $str($c['next'] ?? '') ?: null], $s['choices'] ?? [])) : null,
            ], fn ($v) => $v !== null), is_array($story['scenes'] ?? null) ? $story['scenes'] : [])),
        ];
    }

    /** Shape errors in interactive stories, keyed for the form. */
    public static function storyErrors(array $content): array
    {
        $out = [];
        foreach ($content['lessons'] ?? [] as $i => $l) {
            if (($l['type'] ?? null) === 'interactive') {
                foreach (Story::structureErrors($l['story'] ?? null) as $k => $msg) {
                    $out["content.lessons.{$i}.story.{$k}"] = '"'.($l['title'] ?? 'Story').'": '.$msg;
                }
            }
        }

        return $out;
    }

    /** @return string[] what still blocks publishing (empty = ready). */
    public static function publishProblems(array $c): array
    {
        $p = [];
        $kid = collect($c['lessons'] ?? [])->where('audience', 'kid');
        filled($c['title'] ?? null) || $p[] = 'Add a title.';
        filled($c['summary'] ?? null) || $p[] = 'Add a short summary.';
        count($c['objectives'] ?? []) > 0 || $p[] = 'Add at least one learning objective.';
        $actions = $c['home_actions'] ?? [];
        count($actions) > 0 || $p[] = 'Add at least one home action a parent can confirm.';
        foreach ($actions as $i => $a) {
            filled($a['instructions'] ?? null) || $p[] = 'Home action "'.($a['title'] ?: ($i + 1)).'": write the instructions.';
        }
        $kid->where('week', 2)->isNotEmpty() || $p[] = 'Add at least one Week 2 story (text or interactive) for children.';
        collect($c['lessons'] ?? [])->where('audience', 'teacher')->where('week', 1)->isNotEmpty() || $p[] = 'Add the Week 1 teacher guide or class plan.';
        $questions = $c['questions'] ?? [];
        if (count($questions) < 3 || count($questions) > 5) {
            $p[] = 'The quiz needs 3–5 questions (it has '.count($questions).').';
        }
        foreach ($questions as $i => $q) {
            if (($q['correct_index'] ?? 0) >= count($q['options'] ?? [])) {
                $p[] = 'Question '.($i + 1).': the correct answer is not one of its options.';
            }
        }
        empty($c['game_config']) && $p[] = 'Fill in the game settings.';
        ($c['bonus_points'] ?? 0) > 0 || $p[] = 'Set the Bonus Points for finishing the module.';
        foreach ($c['lessons'] ?? [] as $l) {
            if ($l['type'] === 'interactive') {
                array_push($p, ...Story::structureErrors($l['story'] ?? null) ?: Story::publishProblems($l['story'], $l['title']));
            }
        }
        foreach ($c['lessons'] ?? [] as $i => $l) {
            if (in_array($l['type'], ['video', 'image', 'pdf']) && ! ($l['media_path'] ?? null) && ! ($l['media_url'] ?? null)) {
                $p[] = "Lesson \"{$l['title']}\" is a {$l['type']} but has no file or link.";
            }
        }

        return $p;
    }

    /** Built-in game engines, with an example config to start from. */
    public static function games(): array
    {
        return LearningModule::orderBy('number')->get(['game_key', 'title', 'game_config'])->unique('game_key')
            ->mapWithKeys(fn ($m) => [$m->game_key => ['example' => $m->title, 'config' => $m->game_config]])->all();
    }

    public static function fromModule(LearningModule $m): array
    {
        $m->loadMissing(['lessons' => fn ($q) => $q->orderBy('week')->orderBy('sort'), 'questions']);

        return self::clean([
            ...$m->only(self::FIELDS),
            'lessons' => $m->lessons->map->only(['uid', 'week', 'audience', 'title', 'type', 'body', 'story', 'media_path', 'media_url'])->all(),
            'questions' => $m->questions->sortBy('sort')->map->only(['question', 'options', 'correct_index', 'explanation'])->values()->all(),
        ]);
    }
}
