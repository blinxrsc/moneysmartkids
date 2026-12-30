<?php

namespace App\Support;

/**
 * A home action defined in a module (URS FR-015): title, objective, instructions, week it opens,
 * due date (days after the week opens), checklist, evidence rule, verification rule, reward points.
 */
final class HomeAction
{
    public const EVIDENCE = ['none' => 'Nothing to upload', 'note' => 'A short note', 'photo' => 'A photo', 'photo_or_note' => 'A photo or a note'];

    public const VERIFICATION = ['parent' => 'Parent confirms', 'parent_teacher' => 'Parent confirms, then the teacher reviews'];

    public const MAX_PER_MODULE = 3;

    public static function rules(string $prefix): array
    {
        return [
            $prefix => 'nullable|array|max:'.self::MAX_PER_MODULE,
            "$prefix.*.uid" => 'nullable|uuid',
            "$prefix.*.week" => 'required|integer|between:1,4',
            "$prefix.*.title" => 'required|string|max:80',
            "$prefix.*.objective" => 'nullable|string|max:200',
            "$prefix.*.instructions" => 'nullable|string|max:1000',
            "$prefix.*.due_days" => 'required|integer|between:1,28',
            "$prefix.*.checklist" => 'nullable|array|max:8',
            "$prefix.*.checklist.*" => 'nullable|string|max:120',
            "$prefix.*.evidence" => 'required|in:'.implode(',', array_keys(self::EVIDENCE)),
            "$prefix.*.verification" => 'required|in:'.implode(',', array_keys(self::VERIFICATION)),
            "$prefix.*.points" => 'required|integer|between:0,1000',
        ];
    }

    public static function clean(array $a): array
    {
        return [
            'uid' => isset($a['uid']) && \Illuminate\Support\Str::isUuid($a['uid']) ? $a['uid'] : (string) \Illuminate\Support\Str::uuid(),
            'week' => (int) ($a['week'] ?? 2), 'title' => trim((string) ($a['title'] ?? '')),
            'objective' => trim((string) ($a['objective'] ?? '')) ?: null, 'instructions' => trim((string) ($a['instructions'] ?? '')) ?: null,
            'due_days' => (int) ($a['due_days'] ?? 7),
            'checklist' => array_values(array_filter(array_map(fn ($c) => trim((string) $c), $a['checklist'] ?? []), 'strlen')),
            'evidence' => array_key_exists($a['evidence'] ?? '', self::EVIDENCE) ? $a['evidence'] : 'note',
            'verification' => array_key_exists($a['verification'] ?? '', self::VERIFICATION) ? $a['verification'] : 'parent',
            'points' => (int) ($a['points'] ?? 50),
        ];
    }

    public static function blank(): array
    {
        return ['uid' => null, 'week' => 2, 'title' => 'Home mission', 'objective' => '', 'instructions' => '', 'due_days' => 7, 'checklist' => [], 'evidence' => 'note', 'verification' => 'parent', 'points' => 50];
    }
}
