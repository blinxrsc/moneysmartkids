<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Child;
use App\Models\Cohort;
use Illuminate\Validation\ValidationException;

/** Places a student in a cohort at their centre (rolling monthly intake). */
class EnrolmentService
{
    /**
     * Finds the best open cohort for the child: same centre and age group, this month's
     * intake first, then the nearest upcoming one, skipping full cohorts.
     */
    public function suggestCohort(Child $child): ?Cohort
    {
        if (! $child->centre_id) {
            return null;
        }
        $thisMonth = now()->startOfMonth()->toDateString();

        return Cohort::where('centre_id', $child->centre_id)
            ->where('age_group', $child->tierKey())
            ->whereIn('status', ['planned', 'active'])
            ->whereDate('intake_month', '>=', $thisMonth)
            ->orderBy('intake_month')
            ->get()
            ->first(fn (Cohort $c) => ! $c->isFull());
    }

    /** Auto-assign on registration. Returns the cohort, or null when the centre will assign one. */
    public function autoAssign(Child $child): ?Cohort
    {
        $cohort = $this->suggestCohort($child);
        if ($cohort) {
            $child->update(['cohort_id' => $cohort->id]);
            AuditLog::record('student.cohort_assigned', $child, ['cohort' => $cohort->name, 'by' => 'auto']);
        }

        return $cohort;
    }

    /** Manual assignment by HQ or the licensee. */
    public function assign(Child $child, ?Cohort $cohort): void
    {
        if ($cohort && $cohort->centre_id !== $child->centre_id) {
            throw ValidationException::withMessages(['cohort_id' => 'That cohort belongs to a different centre.']);
        }
        if ($cohort && $cohort->id !== $child->cohort_id && $cohort->isFull()) {
            throw ValidationException::withMessages(['cohort_id' => "{$cohort->name} is full."]);
        }
        $from = $child->cohort?->name;
        $child->update(['cohort_id' => $cohort?->id]);
        AuditLog::record('student.cohort_assigned', $child, ['from' => $from, 'to' => $cohort?->name, 'by' => 'manual']);
    }
}
