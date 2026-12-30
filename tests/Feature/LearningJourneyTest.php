<?php

namespace Tests\Feature;

use App\Models\Centre;
use App\Models\Child;
use App\Models\Cohort;
use App\Models\LearningModule;
use App\Models\Plan;
use App\Models\User;
use App\Services\JourneyService;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** URS Module 4: Learning Journey (FR-009 cohort-based release, FR-010 four-week structure). */
class LearningJourneyTest extends TestCase
{
    use RefreshDatabase;

    private Cohort $cohort;

    private Child $child;

    private User $admin;

    private User $licensee;

    private User $teacher;

    private LearningModule $m1;

    private LearningModule $m2;

    private LearningModule $m3;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ModuleSeeder::class, PlanSeeder::class]);
        $this->travelToMyt('2027-01-01 10:00');

        $this->admin = User::create(['name' => 'HQ', 'email' => 'hq@x.test', 'password' => 'password', 'role' => User::ADMIN]);
        $this->licensee = User::create(['name' => 'Owner', 'email' => 'owner@x.test', 'password' => 'password', 'role' => User::LICENSEE]);
        $centre = Centre::create(['code' => 'MSK-0001', 'name' => 'Cerdik', 'status' => 'active', 'owner_id' => $this->licensee->id, 'royalty_hq_percent' => 60]);
        $this->teacher = User::create(['name' => 'Cikgu', 'email' => 't@x.test', 'password' => 'password', 'role' => User::TEACHER, 'centre_id' => $centre->id]);
        $this->cohort = $centre->cohorts()->create(['name' => 'Jan 2027 · Smart', 'intake_month' => '2027-01-01', 'starts_on' => '2027-01-04', 'age_group' => 'smart', 'status' => 'active']);
        $this->cohort->teachers()->attach($this->teacher->id, ['role' => 'lead']);

        $parent = User::create(['name' => 'P', 'email' => 'p@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $parent->forceFill(['email_verified_at' => now()])->save();
        $this->child = $parent->children()->create(['name' => 'Aina', 'age' => 9, 'age_group' => 'smart', 'access_code' => 'AIN-001', 'centre_id' => $centre->id, 'cohort_id' => $this->cohort->id]);
        $this->child->subscription()->create(['user_id' => $parent->id, 'plan_id' => Plan::where('slug', 'annual')->value('id'), 'status' => 'active', 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);

        foreach ([1, 2, 3] as $n) {
            $this->{"m$n"} = LearningModule::where('tier', 'smart')->where('sequence', $n)->first();
        }
    }

    private function travelToMyt(string $when): void
    {
        Carbon::setTestNow(Carbon::parse($when, 'Asia/Kuala_Lumpur'));
    }

    private function asKid()
    {
        return $this->withSession(['child_id' => $this->child->id]);
    }

    public function test_modules_follow_the_cohort_start_one_month_apart_with_weekly_releases(): void
    {
        $path = app(JourneyService::class)->forCohort($this->cohort);

        $this->assertCount(12, $path);
        $this->assertSame($this->m1->id, $path[0]['module']->id);
        $this->assertSame('2027-01-04', $path[0]['starts_on']);
        $this->assertSame(['2027-01-04', '2027-01-11', '2027-01-18', '2027-01-25'], array_column($path[0]['weeks'], 'starts_on'));
        $this->assertSame('2027-02-04', $path[1]['starts_on']);
        $this->assertSame('2027-02-03', $path[0]['ends_on']);
        $this->assertNull($path[5]['module']);               // the demo has 3 modules per age group
        $this->assertSame('upcoming', $path[0]['status']);    // 1 Jan: before the first class
    }

    public function test_child_only_gets_weeks_that_have_opened(): void
    {
        $this->asKid()->get(route('kid.module', $this->m1->slug))->assertRedirect(route('kid.home'));   // not started yet

        $this->travelToMyt('2027-01-05 09:00');   // week 1: class at the centre
        $this->asKid()->get(route('kid.module', $this->m1->slug))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Kid/Module')->where('currentWeek', 1)->where('storyOpen', false)
                ->where('module.lessons', [])->where('module.mission', null)->where('module.questions', []));
        $this->asKid()->post(route('kid.module.lesson', $this->m1))->assertForbidden();
        $this->asKid()->post(route('kid.module.game', $this->m1), ['score' => 90])->assertForbidden();

        $this->travelToMyt('2027-01-12 09:00');   // week 2: story & mission
        $this->asKid()->get(route('kid.module', $this->m1->slug))->assertInertia(fn ($page) => $page->where('storyOpen', true)->where('playOpen', false)->has('module.lessons', 4));
        $this->asKid()->post(route('kid.module.lesson', $this->m1))->assertRedirect();
        $this->asKid()->post(route('kid.module.game', $this->m1), ['score' => 90])->assertForbidden();

        $this->travelToMyt('2027-01-26 09:00');   // week 4: game & quiz
        $this->asKid()->post(route('kid.module.game', $this->m1), ['score' => 90])->assertRedirect();
        $this->asKid()->get(route('kid.module', $this->m2->slug))->assertRedirect(route('kid.home'));   // month 2 not yet
    }

    public function test_children_never_receive_teacher_or_parent_materials(): void
    {
        $this->travelToMyt('2027-01-26 09:00');
        $this->asKid()->get(route('kid.module', $this->m1->slug))->assertInertia(fn ($page) => $page->has('module.lessons', 4)
            ->where('module.lessons', fn ($lessons) => collect($lessons)->every(fn ($l) => ! str_contains($l['title'], 'class plan') && ! str_contains($l['title'], 'Tip for parents'))));
    }

    public function test_kid_home_shows_only_their_age_groups_journey(): void
    {
        $this->travelToMyt('2027-01-12 09:00');
        $this->asKid()->get(route('kid.home'))->assertInertia(fn ($page) => $page->component('Kid/Home')
            ->has('journey', 3)->where('journey.0.status', 'current')->where('journey.0.current_week', 2)
            ->where('journey.1.status', 'upcoming')->where('journey.0.module.tier', 'smart'));
        $other = LearningModule::where('tier', 'little')->first();
        $this->asKid()->get(route('kid.module', $other->slug))->assertRedirect(route('kid.home'));
    }

    public function test_hq_can_move_a_module_and_the_following_ones(): void
    {
        $this->actingAs($this->admin)->put(route('cohorts.journey.override', [$this->cohort, $this->m2]), ['starts_on' => '2027-02-18', 'shift_following' => true, 'note' => 'CNY break'])
            ->assertSessionHas('success');
        $path = app(JourneyService::class)->forCohort($this->cohort->fresh());
        $this->assertSame('2027-02-18', $path[1]['starts_on']);
        $this->assertSame('2027-03-18', $path[2]['starts_on']);   // moved 14 days too
        $this->assertSame('2027-02-17', $path[0]['ends_on']);     // month 1 runs on until month 2 starts

        $this->actingAs($this->admin)->put(route('cohorts.journey.override', [$this->cohort, $this->m2]), ['starts_on' => '2027-02-18', 'shift_following' => false]);
        $this->assertSame('2027-03-04', app(JourneyService::class)->forCohort($this->cohort->fresh())[2]['starts_on']);

        $this->actingAs($this->admin)->delete(route('cohorts.journey.reset', [$this->cohort, $this->m2]));
        $this->assertSame('2027-02-04', app(JourneyService::class)->forCohort($this->cohort->fresh())[1]['starts_on']);
    }

    public function test_hq_can_hold_or_open_early(): void
    {
        $this->travelToMyt('2027-01-12 09:00');
        $this->actingAs($this->admin)->put(route('cohorts.journey.override', [$this->cohort, $this->m1]), ['held' => true]);
        $this->asKid()->get(route('kid.module', $this->m1->slug))->assertRedirect(route('kid.home'));

        $this->actingAs($this->admin)->put(route('cohorts.journey.override', [$this->cohort, $this->m2]), ['open_all' => true]);
        $this->asKid()->get(route('kid.module', $this->m2->slug))->assertOk()->assertInertia(fn ($page) => $page->where('playOpen', true));

        $this->actingAs($this->admin)->put(route('cohorts.journey.override', [$this->cohort, $this->m3]), ['held' => true, 'open_all' => true])->assertSessionHasErrors('held');

        $this->actingAs($this->admin)->put(route('cohorts.journey.open-all', $this->cohort), ['open' => true]);
        $this->asKid()->get(route('kid.module', $this->m3->slug))->assertOk();
    }

    public function test_only_hq_can_override(): void
    {
        $this->actingAs($this->licensee)->put(route('cohorts.journey.override', [$this->cohort, $this->m2]), ['held' => true])->assertRedirect();
        $this->actingAs($this->teacher)->put(route('cohorts.journey.open-all', $this->cohort), ['open' => true])->assertRedirect();
        $this->assertDatabaseCount('cohort_module_overrides', 0);
        $this->assertFalse($this->cohort->fresh()->journey_open);
    }

    public function test_teachers_see_materials_a_week_before_the_module(): void
    {
        $this->actingAs($this->teacher)->get(route('cohorts.journey', $this->cohort))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Manage/Journey')->where('canOverride', false)
                ->where('journey.0.teacher_open', true)->has('journey.0.materials', 2)     // 1 Jan: month 1 starts 4 Jan
                ->where('journey.1.teacher_open', false)->has('journey.1.materials', 0)->where('journey.1.materials_count', 2));

        $other = User::create(['name' => 'Other', 'email' => 'o@x.test', 'password' => 'password', 'role' => User::TEACHER]);
        $this->actingAs($other)->get(route('cohorts.journey', $this->cohort))->assertForbidden();
        $this->actingAs($this->licensee)->get(route('cohorts.journey', $this->cohort))->assertOk();
    }

    public function test_child_without_a_cohort_gets_a_personal_schedule(): void
    {
        $this->child->update(['cohort_id' => null]);
        $this->child->forceFill(['created_at' => Carbon::parse('2026-12-20 12:00', 'Asia/Kuala_Lumpur')])->save();
        $path = app(JourneyService::class)->forChild($this->child->fresh());
        $this->assertSame('2026-12-20', $path[0]['starts_on']);
        $this->assertSame('current', $path[0]['status']);
        $this->assertSame(2, $path[0]['current_week']);
    }

    public function test_finished_modules_stay_open(): void
    {
        $little = LearningModule::where('tier', 'little')->first();
        $this->child->progress()->create(['learning_module_id' => $little->id, 'completed_at' => now()]);
        $this->asKid()->get(route('kid.module', $little->slug))->assertOk();
        $this->asKid()->get(route('kid.home'))->assertInertia(fn ($page) => $page->has('earlier', 1));
    }

    public function test_hq_can_add_a_module_for_a_month(): void
    {
        $this->actingAs($this->admin)->post(route('admin.modules.store'), ['title' => 'Budget Boss', 'tier' => 'smart', 'sequence' => 4, 'game_key' => $this->m1->game_key])
            ->assertRedirect();
        $new = LearningModule::where('title', 'Budget Boss')->first();
        $this->assertSame(4, $new->sequence);
        $this->assertFalse($new->is_published);
        $this->actingAs($this->admin)->post(route('admin.modules.store'), ['title' => 'Again', 'tier' => 'smart', 'sequence' => 4, 'game_key' => $this->m1->game_key])
            ->assertSessionHasErrors('sequence');
    }
}
