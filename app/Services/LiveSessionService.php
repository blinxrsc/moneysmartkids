<?php

namespace App\Services;

use App\Mail\NoticeMail;
use App\Models\AuditLog;
use App\Models\Child;
use App\Models\Cohort;
use App\Models\LiveSession;
use App\Models\LiveSessionAttendee;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Live classes (URS FR-019, FR-021).
 * - Roster: children in the session's age group, in planned/active cohorts at its centres.
 *   With a module set, only cohorts that are on that module on the session date. Places
 *   beyond capacity go on a waitlist (first placed, first served); the roster follows
 *   cohort changes until the session starts.
 * - Clash check: the trainer can't have two sessions that overlap.
 * - Attendance: marked by the trainer or HQ from 15 minutes before the start.
 * - Reminders: parents get one email in the 24 hours before; and one if it's cancelled.
 */
class LiveSessionService
{
    public const TZ = 'Asia/Kuala_Lumpur';

    public function __construct(private JourneyService $journey) {}

    /** @return Collection<int, Cohort> */
    public function matchingCohorts(LiveSession $s): Collection
    {
        $date = $s->starts_at->copy()->timezone(self::TZ)->toDateString();

        return Cohort::whereIn('centre_id', $s->centres()->pluck('centres.id'))->where('age_group', $s->age_group)
            ->whereIn('status', ['planned', 'active'])->with('overrides')->get()
            ->filter(function (Cohort $c) use ($s, $date) {
                if (! $s->learning_module_id) {
                    return true;
                }
                $entry = collect($this->journey->forCohort($c))->first(fn ($e) => $e['module']?->id === $s->learning_module_id);

                return $entry && $date >= $entry['starts_on'] && $date <= $entry['ends_on'];
            })->values();
    }

    /** Brings the roster in line with the cohorts and capacity. Frozen once the session has started. */
    public function syncRoster(LiveSession $s): void
    {
        if ($s->status !== 'scheduled' || $s->starts_at->isPast()) {
            return;
        }
        DB::transaction(function () use ($s) {
            $cohorts = $this->matchingCohorts($s)->pluck('id');
            $children = Child::whereIn('cohort_id', $cohorts)->orderBy('id')->get(['id', 'cohort_id']);
            $existing = $s->attendees()->get()->keyBy('child_id');

            $s->attendees()->whereIn('status', ['invited', 'waitlist'])->whereNotIn('child_id', $children->pluck('id'))->delete();
            foreach ($children as $c) {
                if (! $existing->has($c->id)) {
                    $s->attendees()->create(['child_id' => $c->id, 'cohort_id' => $c->cohort_id, 'status' => 'waitlist']);
                } elseif ($existing[$c->id]->cohort_id !== $c->cohort_id) {
                    $existing[$c->id]->update(['cohort_id' => $c->cohort_id]);
                }
            }
            // First come (oldest row) first served.
            $ids = $s->attendees()->whereIn('status', ['invited', 'waitlist'])->orderBy('id')->pluck('id');
            $s->attendees()->whereIn('id', $ids->take($s->capacity))->update(['status' => 'invited']);
            $s->attendees()->whereIn('id', $ids->slice($s->capacity))->update(['status' => 'waitlist']);
        });
    }

    /** Keeps the rosters of classes in the next two weeks up to date (run hourly). */
    public function syncUpcoming(): void
    {
        LiveSession::where('status', 'scheduled')->whereBetween('starts_at', [now(), now()->addDays(14)])->each(fn ($s) => $this->syncRoster($s));
    }

    /**
     * Upcoming (and just-finished) classes for these children: [session, attendee rows].
     * The link is only for children with a place (not the waitlist).
     *
     * @return Collection<int, array>
     */
    public function forChildren(Collection $childIds, ?int $moduleId = null): Collection
    {
        return \App\Models\LiveSessionAttendee::whereIn('child_id', $childIds)
            ->whereHas('session', fn ($q) => $q->whereIn('status', ['scheduled', 'cancelled'])->where('starts_at', '>=', now()->subHours(4))->where('starts_at', '<=', now()->addDays(45))
                ->when($moduleId, fn ($w) => $w->where('learning_module_id', $moduleId)))
            ->with(['session.module:id,title,emoji,sequence', 'session.trainer:id,name', 'child:id,name,avatar'])->get()
            ->filter(fn ($a) => $a->session->status === 'scheduled' ? $a->session->endsAt()->isFuture() : $a->session->starts_at->isFuture())
            ->groupBy('live_session_id')
            ->map(fn ($rows) => [
                ...$rows->first()->session->toUi($rows->contains('status', 'invited')),
                'children' => $rows->map(fn ($a) => ['id' => $a->child_id, 'name' => $a->child->name, 'avatar' => $a->child->avatar, 'place' => $a->status === 'waitlist' ? 'waitlist' : 'booked'])->values(),
                'ics_url' => route('live-classes.ics', $rows->first()->live_session_id),
            ])->sortBy('starts_at')->values();
    }

    /** Other sessions of the same trainer that overlap this time. */
    public function clashes(?int $trainerId, Carbon $start, int $minutes, ?int $ignoreId = null): Collection
    {
        if (! $trainerId) {
            return collect();
        }
        $end = $start->copy()->addMinutes($minutes);

        return LiveSession::where('trainer_id', $trainerId)->where('status', 'scheduled')->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('starts_at', '<', $end)->where('starts_at', '>', $start->copy()->subHours(12))->get()
            ->filter(fn ($o) => $o->endsAt()->gt($start))->values();
    }

    public function canMark(User $user, LiveSession $s): bool
    {
        return $user->role === User::ADMIN || $s->trainer_id === $user->id;
    }

    public function mark(LiveSession $s, int $childId, string $status, User $by): void
    {
        if ($s->status === 'cancelled') {
            throw ValidationException::withMessages(['status' => 'This class was cancelled.']);
        }
        if (now()->lt($s->starts_at->copy()->subMinutes(LiveSession::JOIN_EARLY_MINUTES))) {
            throw ValidationException::withMessages(['status' => 'Attendance opens 15 minutes before the class starts.']);
        }
        $a = $s->attendees()->where('child_id', $childId)->firstOrFail();
        $a->update(['status' => $status, 'marked_by' => $by->id, 'marked_at' => now()]);
    }

    /** After the class: everyone invited but not marked is absent, and the session is completed. */
    public function close(LiveSession $s, User $by): int
    {
        if ($s->endsAt()->isFuture()) {
            throw ValidationException::withMessages(['status' => 'You can close the register after the class ends.']);
        }
        $n = $s->attendees()->where('status', 'invited')->update(['status' => 'absent', 'marked_by' => $by->id, 'marked_at' => now()]);
        $s->update(['status' => 'completed']);
        AuditLog::record('live_session.closed', $s, ['marked_absent' => $n]);

        return $n;
    }

    public function cancel(LiveSession $s, string $reason): void
    {
        $s->update(['status' => 'cancelled', 'cancel_reason' => $reason]);
        AuditLog::record('live_session.cancelled', $s, ['reason' => $reason]);
        foreach ($this->parentsOf($s) as [$parent, $names]) {
            $this->email($parent, 'Live class cancelled', [
                "The live class \"{$s->title}\" on ".$this->when($s)." for {$names} has been cancelled.",
                "Reason: {$reason}", 'We\'ll let you know the new time.',
            ]);
        }
    }

    /** Sends the 24-hour reminder for sessions that haven't had one. Returns how many sessions. */
    public function sendReminders(): int
    {
        $this->syncUpcoming();
        $sessions = LiveSession::where('status', 'scheduled')->whereNull('reminded_at')->whereBetween('starts_at', [now(), now()->addDay()])->get();
        foreach ($sessions as $s) {
            $this->syncRoster($s);
            foreach ($this->parentsOf($s) as [$parent, $names]) {
                $this->email($parent, 'Live class tomorrow', [
                    "{$names} has a live online class: \"{$s->title}\", ".$this->when($s).", {$s->duration_minutes} minutes.",
                    'The Join button appears on Family HQ and in your child\'s app 15 minutes before it starts.',
                ], route('parent.dashboard'));
            }
            $s->update(['reminded_at' => now()]);
        }

        return $sessions->count();
    }

    /** @return Collection<int, array{0: User, 1: string}> each parent with their invited children's names */
    private function parentsOf(LiveSession $s): Collection
    {
        return $s->attendees()->whereIn('status', ['invited'])->with('child.parent')->get()
            ->groupBy(fn ($a) => $a->child->parent_id)
            ->map(fn ($rows) => [$rows->first()->child->parent, $rows->pluck('child.name')->implode(' & ')])->values();
    }

    public function when(LiveSession $s): string
    {
        return $s->starts_at->copy()->timezone(self::TZ)->format('l j M Y, g:i A');
    }

    private function email(?User $to, string $title, array $lines, ?string $url = null): void
    {
        if (! $to?->email) {
            return;
        }
        try {
            Mail::to($to->email)->send(new NoticeMail($title, $to->name, $lines, $url ? 'Open Family HQ' : null, $url));
        } catch (Throwable $e) {
            Log::warning('Live class email failed', ['error' => $e->getMessage()]);
        }
    }

    /** iCalendar file so parents can add the class to their phone calendar. */
    public function ics(LiveSession $s, bool $withLink): string
    {
        $fmt = fn (Carbon $t) => $t->copy()->utc()->format('Ymd\THis\Z');
        $esc = fn (string $v) => str_replace(["\\", ';', ',', "\r\n", "\n"], ['\\\\', '\;', '\,', '\n', '\n'], $v);
        $desc = 'Money Smart Kids live class'.($withLink && $s->meeting_url ? ". Join: {$s->meeting_url}" : '');
        $lines = [
            'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Money Smart Kids//Live classes//EN', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
            'BEGIN:VEVENT', 'UID:live-'.$s->id.'@moneysmartkids', 'DTSTAMP:'.$fmt(now()), 'DTSTART:'.$fmt($s->starts_at), 'DTEND:'.$fmt($s->endsAt()),
            'SUMMARY:'.$esc('Money Smart Kids: '.$s->title), 'DESCRIPTION:'.$esc($desc),
            ...($withLink && $s->meeting_url ? ['URL:'.$s->meeting_url, 'LOCATION:'.$esc($s->meeting_url)] : []),
            'STATUS:'.($s->status === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
            'BEGIN:VALARM', 'TRIGGER:-PT30M', 'ACTION:DISPLAY', 'DESCRIPTION:'.$esc($s->title), 'END:VALARM',
            'END:VEVENT', 'END:VCALENDAR',
        ];

        return implode("\r\n", $lines)."\r\n";
    }
}
