<?php

namespace App\Services;

use App\Models\Child;
use App\Models\Cohort;
use App\Models\LearningModule;
use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * URS FR-009 / FR-010: every cohort follows its age group's 12 monthly modules from its own
 * start date (rolling monthly intake, one curriculum). Module n starts n−1 months after the
 * cohort starts; its weeks open on days 1, 8, 15 and 22. HQ can move a module (and, by
 * default, the ones after it), hold it, open it early, or open the whole journey.
 *
 * All dates are worked out in Malaysia time.
 */
class JourneyService
{
    public const TZ = 'Asia/Kuala_Lumpur';

    /** @return Collection<int, LearningModule> keyed by sequence */
    public function modulesFor(string $tier): Collection
    {
        return LearningModule::where('tier', $tier)->where('is_published', true)->whereNotNull('sequence')
            ->where('sequence', '<=', LearningModule::JOURNEY_LENGTH)->orderBy('sequence')->get()->keyBy('sequence');
    }

    /** The journey for a cohort, months 1–12, including months with no module yet (module = null). */
    public function forCohort(Cohort $cohort, ?Carbon $today = null): array
    {
        $cohort->loadMissing('overrides');

        return $this->build($this->modulesFor($cohort->age_group), $cohort->journeyStart(), $cohort->overrides->keyBy('learning_module_id'), (bool) $cohort->journey_open, $today);
    }

    /**
     * A child follows their cohort's journey. A child not yet placed in a cohort gets a
     * personal schedule from the day their profile was made, so they are not left waiting.
     */
    public function forChild(Child $child, ?Carbon $today = null): array
    {
        if ($child->cohort) {
            return $this->forCohort($child->cohort, $today);
        }
        $start = $child->created_at->copy()->timezone(self::TZ)->startOfDay();

        return $this->build($this->modulesFor($child->tierKey()), Carbon::parse($start->toDateString(), self::TZ), collect(), false, $today);
    }

    /** The child's entry for one module, or null if the module isn't on their journey. */
    public function entryFor(Child $child, LearningModule $module): ?array
    {
        return collect($this->forChild($child))->first(fn ($e) => $e['module']?->id === $module->id);
    }

    /** The module and week running now, if any. */
    public function current(array $journey): ?array
    {
        return collect($journey)->first(fn ($e) => $e['status'] === 'current');
    }

    public function nextUp(array $journey): ?array
    {
        return collect($journey)->first(fn ($e) => $e['status'] === 'upcoming' && $e['module']);
    }

    private function build(Collection $modules, Carbon $anchor, Collection $overrides, bool $allOpen, ?Carbon $today): array
    {
        $today = ($today ?? now())->copy()->timezone(self::TZ)->startOfDay();
        $anchor = Carbon::parse($anchor->toDateString(), self::TZ);
        $previewDays = Setting::get('teacher_preview_days');
        $carry = 0;   // days added by HQ moves that shift the following modules
        $starts = [];

        for ($seq = 1; $seq <= LearningModule::JOURNEY_LENGTH; $seq++) {
            $planned = $anchor->copy()->addMonthsNoOverflow($seq - 1)->addDays($carry);
            $module = $modules->get($seq);
            $override = $module ? $overrides->get($module->id) : null;
            $start = $planned;
            if ($override?->starts_on) {
                $start = Carbon::parse($override->starts_on->toDateString(), self::TZ);
                if ($override->shift_following) {
                    $carry += (int) round($planned->diffInDays($start, false));
                }
            }
            $starts[$seq] = [$module, $override, $start];
        }

        $out = [];
        foreach ($starts as $seq => [$module, $override, $start]) {
            $next = $starts[$seq + 1][2] ?? $start->copy()->addMonthNoOverflow();
            $end = $next->copy()->subDay();
            if ($end->lt($start->copy()->addDays(21))) {
                $end = $start->copy()->addDays(27);       // a module always gets its four weeks
            }
            $held = (bool) $override?->held;
            $openAll = $allOpen || (bool) $override?->open_all;

            $weeks = [];
            foreach (LearningModule::WEEKS as $w => $meta) {
                $wStart = $start->copy()->addDays(7 * ($w - 1));
                $weeks[$w] = [
                    'week' => $w, ...$meta,
                    'starts_on' => $wStart->toDateString(),
                    'open' => $module !== null && ! $held && ($openAll || $today->gte($wStart)),
                ];
            }
            $currentWeek = null;
            if ($today->between($start, $end)) {
                $currentWeek = min(4, intdiv((int) round($start->diffInDays($today)), 7) + 1);
            }

            $status = match (true) {
                $held => 'held',
                $today->lt($start) && ! $openAll => 'upcoming',
                $today->gt($end) => 'past',
                $today->lt($start) => 'open_early',
                default => 'current',
            };

            $out[] = [
                'sequence' => $seq,
                'module' => $module,
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
                'weeks' => $weeks,
                'current_week' => $status === 'current' ? $currentWeek : null,
                'status' => $status,
                'teacher_open' => $module !== null && ($openAll || $today->gte($start->copy()->subDays($previewDays))),
                'override' => $override ? [
                    'starts_on' => $override->starts_on?->toDateString(), 'shift_following' => $override->shift_following,
                    'held' => $override->held, 'open_all' => $override->open_all, 'note' => $override->note,
                ] : null,
            ];
        }

        return $out;
    }

    public function isWeekOpen(?array $entry, int $week): bool
    {
        return $entry !== null && ($entry['weeks'][$week]['open'] ?? false);
    }

    /** Plain array for screens (module reduced to its card fields). */
    public static function toUi(array $journey, array $progress = []): array
    {
        return array_map(fn ($e) => [
            ...collect($e)->except('module')->all(),
            'module' => $e['module'] ? [
                ...$e['module']->only(['id', 'number', 'slug', 'title', 'emoji', 'color', 'tier', 'summary', 'bonus_points', 'week_notes']),
                'status' => $progress[$e['module']->id] ?? 'new',
            ] : null,
        ], $journey);
    }
}
