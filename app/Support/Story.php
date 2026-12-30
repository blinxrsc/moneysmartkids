<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Interactive story (URS FR-013): characters plus scenes. A scene is one of
 *  - narration: a character says something, then `next`
 *  - question:  a question with 2–4 options, one or more correct, feedback per option, then `next`
 *  - choice:    "What would you do?" 2–3 choices, each with feedback and its own `next` (branching)
 *  - end:       an ending (good / okay / try again) with a message
 * Every scene can have narration text, an image and an audio file (narration recording).
 *
 * Shape: {characters: [{id, name, emoji}], start: sceneId, scenes: [{id, kind, title?, character?,
 *   text, background?, image_path?, audio_path?, next?, options?: [{text, correct, feedback}],
 *   choices?: [{text, feedback, next}], outcome?}]}
 */
final class Story
{
    public const KINDS = ['narration' => 'Narration', 'question' => 'Question', 'choice' => 'Choice (branch)', 'end' => 'Ending'];

    public const OUTCOMES = ['good' => 'Great ending', 'okay' => 'Okay ending', 'retry' => 'Try-again ending'];

    public const MAX_SCENES = 40;

    private const ID = '/^[a-z0-9_-]{1,40}$/';

    private const MEDIA = '#^modules/[A-Za-z0-9/_.\-]+$#';

    /** Blank story to start from in the builder. */
    public static function starter(): array
    {
        return [
            'characters' => [['id' => 'mubin', 'name' => 'Mubin', 'emoji' => '🐷']],
            'start' => 's1',
            'scenes' => [
                ['id' => 's1', 'kind' => 'narration', 'character' => 'mubin', 'text' => 'Hi! Today we have a money adventure…', 'background' => '🏫', 'next' => 's2'],
                ['id' => 's2', 'kind' => 'end', 'outcome' => 'good', 'title' => 'The end', 'text' => 'Well done!'],
            ],
        ];
    }

    /** @return string[] problems with the shape that stop a draft being saved. */
    public static function structureErrors(mixed $story): array
    {
        if (! is_array($story)) {
            return ['The story is missing.'];
        }
        $e = [];
        $chars = $story['characters'] ?? [];
        $scenes = $story['scenes'] ?? [];
        if (! is_array($chars) || count($chars) > 8) {
            $e[] = 'A story can have up to 8 characters.';
            $chars = [];
        }
        if (! is_array($scenes) || $scenes === [] || count($scenes) > self::MAX_SCENES) {
            return [...$e, 'A story needs 1–'.self::MAX_SCENES.' scenes.'];
        }
        $charIds = [];
        foreach ($chars as $c) {
            if (! preg_match(self::ID, (string) ($c['id'] ?? '')) || mb_strlen((string) ($c['name'] ?? '')) < 1 || mb_strlen((string) ($c['name'] ?? '')) > 40 || mb_strlen((string) ($c['emoji'] ?? '')) > 16) {
                $e[] = 'Each character needs an id (lowercase letters, numbers, - or _), a name up to 40 characters and an emoji.';
                break;
            }
            $charIds[] = $c['id'];
        }
        $ids = array_map(fn ($s) => (string) ($s['id'] ?? ''), $scenes);
        if (count($ids) !== count(array_unique($ids))) {
            $e[] = 'Two scenes have the same id.';
        }
        if (! in_array($story['start'] ?? null, $ids, true)) {
            $e[] = 'The first scene is not set.';
        }
        foreach ($scenes as $n => $s) {
            $label = 'Scene '.($n + 1);
            $kind = $s['kind'] ?? null;
            if (! preg_match(self::ID, (string) ($s['id'] ?? ''))) {
                $e[] = "$label: the id may use lowercase letters, numbers, - and _ (max 40).";
            }
            if (! array_key_exists($kind, self::KINDS)) {
                $e[] = "$label: unknown kind.";

                continue;
            }
            if (mb_strlen((string) ($s['text'] ?? '')) > 600 || mb_strlen((string) ($s['title'] ?? '')) > 80 || mb_strlen((string) ($s['background'] ?? '')) > 16) {
                $e[] = "$label: text is too long (600 characters for narration, 80 for the title).";
            }
            if (! empty($s['character']) && ! in_array($s['character'], $charIds, true)) {
                $e[] = "$label: the character doesn't exist.";
            }
            foreach (['image_path', 'audio_path'] as $f) {
                if (! empty($s[$f]) && ! preg_match(self::MEDIA, (string) $s[$f])) {
                    $e[] = "$label: invalid file.";
                }
            }
            $target = fn ($t) => $t === null || $t === '' || in_array($t, $ids, true);
            if (in_array($kind, ['narration', 'question']) && ! $target($s['next'] ?? null)) {
                $e[] = "$label: goes to a scene that doesn't exist.";
            }
            if ($kind === 'question') {
                $opts = $s['options'] ?? [];
                if (! is_array($opts) || count($opts) < 2 || count($opts) > 4) {
                    $e[] = "$label: a question needs 2–4 options.";
                } else {
                    foreach ($opts as $o) {
                        if (mb_strlen((string) ($o['text'] ?? '')) > 120 || mb_strlen((string) ($o['feedback'] ?? '')) > 200) {
                            $e[] = "$label: options are up to 120 characters, feedback up to 200.";
                            break;
                        }
                    }
                }
            }
            if ($kind === 'choice') {
                $ch = $s['choices'] ?? [];
                if (! is_array($ch) || count($ch) < 2 || count($ch) > 3) {
                    $e[] = "$label: a choice needs 2–3 options.";
                } else {
                    foreach ($ch as $c) {
                        if (mb_strlen((string) ($c['text'] ?? '')) > 120 || mb_strlen((string) ($c['feedback'] ?? '')) > 200 || ! $target($c['next'] ?? null)) {
                            $e[] = "$label: each choice needs text (120), optional feedback (200) and a scene to go to.";
                            break;
                        }
                    }
                }
            }
            if ($kind === 'end' && ! array_key_exists($s['outcome'] ?? 'good', self::OUTCOMES)) {
                $e[] = "$label: unknown ending type.";
            }
        }

        return array_values(array_unique($e));
    }

    /** @return string[] what must be finished before the module can be published. */
    public static function publishProblems(array $story, string $title): array
    {
        $p = [];
        $scenes = collect($story['scenes'] ?? [])->keyBy('id');
        foreach ($scenes as $s) {
            $name = "Story \"{$title}\", scene ".($s['title'] ?? $s['id']);
            if (in_array($s['kind'], ['narration', 'question']) && empty($s['next'])) {
                $p[] = "$name: choose the next scene.";
            }
            if ($s['kind'] === 'choice' && collect($s['choices'] ?? [])->contains(fn ($c) => empty($c['next']))) {
                $p[] = "$name: every choice needs a scene to go to.";
            }
            if ($s['kind'] === 'question' && ! collect($s['options'] ?? [])->contains('correct', true)) {
                $p[] = "$name: mark at least one correct answer.";
            }
            if (in_array($s['kind'], ['narration', 'question', 'choice']) && trim((string) ($s['text'] ?? '')) === '') {
                $p[] = "$name: add the narration or question text.";
            }
        }
        // Every scene must be reachable from the start, and the start must lead to an ending.
        $seen = [];
        $stack = [$story['start'] ?? null];
        while ($stack) {
            $id = array_pop($stack);
            if ($id === null || isset($seen[$id]) || ! $scenes->has($id)) {
                continue;
            }
            $seen[$id] = true;
            foreach (self::targets($scenes[$id]) as $t) {
                $stack[] = $t;
            }
        }
        if (! collect(array_keys($seen))->contains(fn ($id) => ($scenes[$id]['kind'] ?? null) === 'end')) {
            $p[] = "Story \"{$title}\": no ending can be reached from the first scene.";
        }
        $unreached = $scenes->keys()->diff(array_keys($seen));
        if ($unreached->isNotEmpty()) {
            $p[] = "Story \"{$title}\": these scenes can't be reached: ".$unreached->implode(', ').'.';
        }

        return $p;
    }

    public static function targets(array $scene): array
    {
        return match ($scene['kind'] ?? null) {
            'narration', 'question' => array_filter([$scene['next'] ?? null]),
            'choice' => array_values(array_filter(array_column($scene['choices'] ?? [], 'next'))),
            default => [],
        };
    }

    public static function scene(array $story, ?string $id): ?array
    {
        return collect($story['scenes'] ?? [])->firstWhere('id', $id);
    }

    /** What a child's app receives: file URLs, and no answers or feedback (the server checks those). */
    public static function forKid(array $story): array
    {
        $url = fn ($p) => $p ? Storage::disk('public')->url($p) : null;

        return [
            'characters' => array_values($story['characters'] ?? []),
            'start' => $story['start'] ?? null,
            'scenes' => array_values(array_map(fn ($s) => [
                ...collect($s)->only(['id', 'kind', 'title', 'character', 'text', 'background', 'next', 'outcome'])->all(),
                'image' => $url($s['image_path'] ?? null), 'audio' => $url($s['audio_path'] ?? null),
                'options' => isset($s['options']) ? array_map(fn ($o) => ['text' => $o['text'] ?? ''], $s['options']) : null,
                'choices' => isset($s['choices']) ? array_map(fn ($c) => ['text' => $c['text'] ?? '', 'next' => $c['next'] ?? null], $s['choices']) : null,
            ], $story['scenes'] ?? [])),
        ];
    }
}
