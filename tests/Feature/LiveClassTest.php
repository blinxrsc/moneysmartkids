<?php

namespace Tests\Feature;

use App\Mail\NoticeMail;
use App\Models\Centre;
use App\Models\Child;
use App\Models\Cohort;
use App\Models\LearningModule;
use App\Models\LiveSession;
use App\Models\Plan;
use App\Models\User;
use App\Services\LiveSessionService;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** URS Module 8: Live class management (FR-019 session creation, FR-021 Google Meet). */
class LiveClassTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $trainer;

    private User $parent;

    private Centre $centre;

    private Cohort $cohort;

    private LearningModule $m2;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seed([ModuleSeeder::class, PlanSeeder::class]);
        Carbon::setTestNow(Carbon::parse('2027-01-05 10:00', 'Asia/Kuala_Lumpur'));
        $this->admin = User::create(['name' => 'HQ', 'email' => 'hq@x.test', 'password' => 'password', 'role' => User::ADMIN]);
        $this->trainer = User::create(['name' => 'Coach', 'email' => 'coach@x.test', 'password' => 'password', 'role' => User::TRAINER]);
        $owner = User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'password', 'role' => User::LICENSEE]);
        $this->centre = Centre::create(['code' => 'MSK-0001', 'name' => 'Cerdik', 'status' => 'active', 'owner_id' => $owner->id, 'royalty_hq_percent' => 60]);
        // Started 1 Dec 2026, so month 2 runs through January.
        $this->cohort = $this->centre->cohorts()->create(['name' => 'Dec · Smart', 'intake_month' => '2026-12-01', 'age_group' => 'smart', 'status' => 'active']);
        $this->parent = $this->makeParent('p@x.test');
        $this->m2 = LearningModule::where('tier', 'smart')->where('sequence', 2)->first();
    }

    private function makeParent(string $email): User
    {
        $p = User::create(['name' => 'Parent '.$email, 'email' => $email, 'password' => 'password', 'role' => User::PARENT]);
        $p->forceFill(['email_verified_at' => now()])->save();

        return $p;
    }

    private function kid(string $name, ?Cohort $cohort = null, ?User $parent = null): Child
    {
        $c = ($parent ?? $this->parent)->children()->create(['name' => $name, 'age' => 9, 'age_group' => 'smart', 'access_code' => strtoupper(substr($name, 0, 3)).'-'.rand(100, 999), 'centre_id' => $this->centre->id, 'cohort_id' => ($cohort ?? $this->cohort)->id]);
        $c->subscription()->create(['user_id' => $c->parent_id, 'plan_id' => Plan::where('slug', 'annual')->value('id'), 'status' => 'active', 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);

        return $c;
    }

    private function schedule(array $over = []): LiveSession
    {
        $this->actingAs($this->admin)->post(route('live-classes.store'), [
            'title' => 'Month 2 live', 'age_group' => 'smart', 'learning_module_id' => $this->m2->id, 'date' => '2027-01-15', 'time' => '16:00',
            'duration_minutes' => 60, 'capacity' => 2, 'trainer_id' => $this->trainer->id, 'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            'centre_ids' => [$this->centre->id], ...$over,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return LiveSession::latest('id')->first();
    }

    public function test_hq_schedules_a_class_and_the_roster_fills_with_a_waitlist(): void
    {
        $a = $this->kid('Aina'); $b = $this->kid('Ben'); $c = $this->kid('Cara');
        $otherCentre = Centre::create(['code' => 'MSK-0002', 'name' => 'Other', 'status' => 'active', 'owner_id' => $this->centre->owner_id, 'royalty_hq_percent' => 60]);
        $elsewhere = $otherCentre->cohorts()->create(['name' => 'Other', 'intake_month' => '2026-12-01', 'age_group' => 'smart', 'status' => 'active']);
        $this->kid('Dan', $elsewhere);
        $late = $this->centre->cohorts()->create(['name' => 'Jan · Smart', 'intake_month' => '2027-01-01', 'age_group' => 'smart', 'status' => 'planned']);
        $this->kid('Eve', $late);      // on month 1 on the 15th, not month 2

        $s = $this->schedule();
        $this->assertSame('2027-01-15 08:00:00', $s->starts_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('google_meet', $s->provider);
        $status = $s->attendees()->pluck('status', 'child_id');
        $this->assertSame(['invited', 'invited', 'waitlist'], [$status[$a->id], $status[$b->id], $status[$c->id]]);
        $this->assertCount(3, $status);

        $this->actingAs($this->admin)->put(route('live-classes.update', $s), [...$this->formFor($s), 'capacity' => 5])->assertSessionHasNoErrors();
        $this->assertSame(3, $s->attendees()->where('status', 'invited')->count());
    }

    private function formFor(LiveSession $s): array
    {
        $local = $s->starts_at->copy()->timezone('Asia/Kuala_Lumpur');

        return ['title' => $s->title, 'age_group' => $s->age_group, 'learning_module_id' => $s->learning_module_id, 'date' => $local->format('Y-m-d'), 'time' => $local->format('H:i'),
            'duration_minutes' => $s->duration_minutes, 'capacity' => $s->capacity, 'trainer_id' => $s->trainer_id, 'meeting_url' => $s->meeting_url, 'centre_ids' => $s->centres()->pluck('centres.id')->all()];
    }

    public function test_bad_schedules_are_refused(): void
    {
        $this->schedule();
        $post = fn (array $over) => $this->actingAs($this->admin)->post(route('live-classes.store'), [
            'title' => 'X', 'age_group' => 'smart', 'date' => '2027-01-20', 'time' => '10:00', 'duration_minutes' => 60, 'capacity' => 10, 'centre_ids' => [$this->centre->id], ...$over]);
        $post(['date' => '2027-01-01'])->assertSessionHasErrors('date');
        $post(['learning_module_id' => LearningModule::where('tier', 'little')->value('id')])->assertSessionHasErrors('learning_module_id');
        $post(['meeting_url' => 'http://meet.google.com/abc'])->assertSessionHasErrors('meeting_url');
        $post(['date' => '2027-01-15', 'time' => '16:30', 'trainer_id' => $this->trainer->id])->assertSessionHasErrors('trainer_id');   // clash
        $post(['date' => '2027-01-15', 'time' => '17:00', 'trainer_id' => $this->trainer->id])->assertSessionHasNoErrors();             // back to back is fine
        $this->actingAs($this->trainer)->post(route('live-classes.store'), [])->assertRedirect();                                         // HQ only
    }

    public function test_the_roster_follows_cohorts_until_the_class_starts(): void
    {
        $a = $this->kid('Aina');
        $s = $this->schedule(['capacity' => 10]);
        $b = $this->kid('Ben');
        app(LiveSessionService::class)->syncUpcoming();
        $this->assertTrue($s->attendees()->where('child_id', $b->id)->exists());
        $a->update(['cohort_id' => null]);
        app(LiveSessionService::class)->syncRoster($s);
        $this->assertFalse($s->attendees()->where('child_id', $a->id)->exists());

        Carbon::setTestNow(Carbon::parse('2027-01-15 16:10', 'Asia/Kuala_Lumpur'));
        $c = $this->kid('Cara');
        app(LiveSessionService::class)->syncRoster($s);
        $this->assertFalse($s->attendees()->where('child_id', $c->id)->exists());     // frozen once started
    }

    public function test_the_trainer_takes_attendance_and_closes_the_register(): void
    {
        $a = $this->kid('Aina'); $b = $this->kid('Ben');
        $s = $this->schedule(['capacity' => 10]);
        $this->actingAs($this->trainer)->post(route('live-classes.mark', $s), ['child_id' => $a->id, 'status' => 'present'])->assertSessionHasErrors('status');   // too early

        Carbon::setTestNow(Carbon::parse('2027-01-15 15:50', 'Asia/Kuala_Lumpur'));
        $this->actingAs($this->trainer)->get(route('live-classes.show', $s))->assertOk()->assertInertia(fn ($p) => $p->component('Admin/LiveClass')->where('canMark', true)->where('canEdit', false)->has('roster', 2));
        $this->actingAs($this->trainer)->post(route('live-classes.mark', $s), ['child_id' => $a->id, 'status' => 'present'])->assertSessionHasNoErrors();
        $other = User::create(['name' => 'Other', 'email' => 'other@x.test', 'password' => 'password', 'role' => User::TRAINER]);
        $this->actingAs($other)->post(route('live-classes.mark', $s), ['child_id' => $b->id, 'status' => 'present'])->assertForbidden();
        $this->actingAs($other)->get(route('live-classes.show', $s))->assertForbidden();
        $this->actingAs($this->trainer)->post(route('live-classes.close', $s))->assertSessionHasErrors('status');      // not over yet

        Carbon::setTestNow(Carbon::parse('2027-01-15 17:05', 'Asia/Kuala_Lumpur'));
        $this->actingAs($this->trainer)->post(route('live-classes.close', $s))->assertSessionHas('success');
        $this->assertSame('completed', $s->fresh()->status);
        $this->assertSame(['present', 'absent'], [$s->attendees()->where('child_id', $a->id)->value('status'), $s->attendees()->where('child_id', $b->id)->value('status')]);
    }

    public function test_parents_see_the_link_only_for_booked_children_and_get_a_calendar_file(): void
    {
        $a = $this->kid('Aina');
        $waitParent = $this->makeParent('w@x.test');
        $this->kid('Ben');
        $w = $this->kid('Wan', null, $waitParent);
        $s = $this->schedule(['capacity' => 2]);
        $this->assertSame('waitlist', $s->attendees()->where('child_id', $w->id)->value('status'));

        $this->actingAs($this->parent)->get(route('parent.dashboard'))->assertInertia(fn ($p) => $p->has('liveClasses', 1)
            ->where('liveClasses.0.meeting_url', 'https://meet.google.com/abc-defg-hij')->where('liveClasses.0.joinable', false));
        $this->actingAs($waitParent)->get(route('parent.dashboard'))->assertInertia(fn ($p) => $p->where('liveClasses.0.meeting_url', null)->where('liveClasses.0.children.0.place', 'waitlist'));

        $ics = $this->actingAs($this->parent)->get(route('live-classes.ics', $s))->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=utf-8')->getContent();
        $this->assertStringContainsString('DTSTART:20270115T080000Z', $ics);
        $this->assertStringContainsString('meet.google.com/abc-defg-hij', $ics);
        $this->actingAs($waitParent)->get(route('live-classes.ics', $s))->assertNotFound();

        Carbon::setTestNow(Carbon::parse('2027-01-15 15:50', 'Asia/Kuala_Lumpur'));
        $this->withSession(['child_id' => $a->id])->get(route('kid.module', $this->m2->slug))->assertInertia(fn ($p) => $p->where('liveClasses.0.joinable', true));
        $this->withSession(['child_id' => $a->id])->get(route('kid.home'))->assertInertia(fn ($p) => $p->where('liveClasses.0.title', 'Month 2 live'));
    }

    public function test_parents_get_one_reminder_and_a_cancellation_email(): void
    {
        $this->kid('Aina');
        $s = $this->schedule();
        $this->assertSame(0, app(LiveSessionService::class)->sendReminders());      // 10 days away
        Carbon::setTestNow(Carbon::parse('2027-01-14 18:00', 'Asia/Kuala_Lumpur'));
        $this->assertSame(1, app(LiveSessionService::class)->sendReminders());
        $this->assertSame(0, app(LiveSessionService::class)->sendReminders());
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->title === 'Live class tomorrow' && $m->hasTo('p@x.test'));

        $this->actingAs($this->admin)->post(route('live-classes.cancel', $s), ['reason' => 'Trainer unwell'])->assertSessionHas('success');
        $this->assertSame('cancelled', $s->fresh()->status);
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->title === 'Live class cancelled');
        $this->actingAs($this->parent)->get(route('parent.dashboard'))->assertInertia(fn ($p) => $p->where('liveClasses.0.status', 'cancelled')->where('liveClasses.0.joinable', false));
    }

    public function test_link_provider_is_detected(): void
    {
        $this->assertSame('google_meet', LiveSession::providerFor('https://meet.google.com/abc-defg-hij'));
        $this->assertSame('zoom', LiveSession::providerFor('https://us02web.zoom.us/j/123'));
        $this->assertSame('teams', LiveSession::providerFor('https://teams.microsoft.com/l/meetup-join/x'));
        $this->assertSame('other', LiveSession::providerFor('https://example.com/room'));
    }
}
