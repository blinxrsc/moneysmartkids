<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\GoldPrice;
use App\Models\LearningModule;
use App\Models\ModuleProgress;
use App\Models\Plan;
use App\Models\Redemption;
use App\Models\User;
use App\Services\PointsService;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RewardsFlowTest extends TestCase
{
    use RefreshDatabase;

    private PointsService $points;

    private User $parent;

    private Child $child;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModuleSeeder::class);
        $plan = Plan::create(['slug' => 'family', 'name' => 'Family', 'price_cents' => 2990, 'max_children' => 3]);
        $this->parent = User::create(['name' => 'P', 'email' => 'p@x.test', 'password' => 'password', 'role' => 'parent']);
        $this->parent->subscriptions()->create(['plan_id' => $plan->id, 'status' => 'active', 'current_period_end' => now()->addMonth()]);
        $this->child = $this->parent->children()->create(['name' => 'Aina', 'age' => 6, 'access_code' => 'AAA-111']);
        // Not in a cohort: a personal journey from the profile date. Back-date it so months 1–3 are open.
        $this->child->forceFill(['created_at' => now()->subMonths(3)])->save();
        $this->points = app(PointsService::class);
    }

    private function vault(): int
    {
        return $this->child->fresh()->balances()['vault'];
    }

    public function test_completing_a_module_pays_once_with_perfect_bonus(): void
    {
        $module = LearningModule::where('tier', 'little')->where('sequence', 1)->first();
        // Month 1 has an interactive story, which must be finished before the lesson counts.
        foreach ($module->lessons()->where('type', 'interactive')->get() as $story) {
            \App\Models\StoryProgress::create(['child_id' => $this->child->id, 'learning_module_id' => $module->id, 'lesson_uid' => $story->uid, 'scene_id' => 'end_good', 'completed_at' => now()]);
        }
        $this->withSession(['child_id' => $this->child->id]);
        $this->post(route('kid.module.lesson', $module))->assertRedirect();
        $this->post(route('kid.module.game', $module), ['score' => 80]);
        $answers = $module->questions->mapWithKeys(fn ($q) => [$q->id => $q->correct_index])->all();
        $this->post(route('kid.module.quiz', $module), ['answers' => $answers]);
        $this->post(route('kid.module.quiz', $module), ['answers' => $answers]); // replay pays nothing

        $b = $this->child->fresh()->balances();
        $this->assertSame(120, $b['pocket']); // 100 + 20% perfect bonus
        $this->assertSame(120, $this->child->fresh()->xp);
    }

    public function test_failed_quiz_does_not_complete(): void
    {
        $module = LearningModule::where('tier', 'little')->where('sequence', 2)->first();
        $this->withSession(['child_id' => $this->child->id]);
        $this->post(route('kid.module.lesson', $module));
        $this->post(route('kid.module.game', $module), ['score' => 90]);
        $wrong = $module->questions->mapWithKeys(fn ($q) => [$q->id => ($q->correct_index + 1) % 3])->all();
        $this->post(route('kid.module.quiz', $module), ['answers' => $wrong]);
        $this->assertNull(ModuleProgress::first()->completed_at);
        $this->assertSame(0, $this->child->fresh()->balances()['pocket']);
    }

    public function test_redemption_cooling_off_approval_and_gold_conversion(): void
    {
        GoldPrice::create(['price_date' => today(), 'rm_per_gram' => 400]);
        $this->points->credit($this->child, 'vault', 3000, 'module', 'test');

        $r = $this->points->requestRedemption($this->child, 'gold', 2000, null);
        $this->assertSame(1000, $this->vault());
        $this->assertSame(2000, $this->child->fresh()->balances()['held']);

        try {
            $this->points->approveRedemption($r, 'GOLD-ACC-1');
            $this->fail('Approval during cooling-off should fail');
        } catch (ValidationException) {
        }

        $this->travel(8)->days();
        $this->points->approveRedemption($r->fresh(), 'GOLD-ACC-1');
        $r->refresh();
        $this->assertSame('approved', $r->status);
        $this->assertEquals(20.0, $r->rm_value);
        $this->assertEquals(0.05, $r->gold_grams); // RM20 / RM400 per gram
        $this->assertSame(0, $this->child->fresh()->balances()['held']);
        $this->assertSame('GOLD-ACC-1', $r->payout_details);

        $this->points->fulfilRedemption($r, 'PARTNER-TX-9');
        $this->assertSame('fulfilled', $r->fresh()->status);
    }

    public function test_cancel_returns_points_with_bonus_and_decline_refunds(): void
    {
        $this->points->credit($this->child, 'vault', 2000, 'module', 'test');
        $r = $this->points->requestRedemption($this->child, 'cash', 1000, null);
        $this->assertSame(50, $this->points->cancelRedemption($r));
        $this->assertSame(2050, $this->vault());

        $r2 = $this->points->requestRedemption($this->child, 'cash', 1000, null);
        $this->points->declineRedemption($r2, 'Not now');
        $this->assertSame(2050, $this->vault());
    }

    public function test_redemption_needs_threshold_in_vault(): void
    {
        $this->points->credit($this->child, 'pocket', 5000, 'module', 'test');
        $this->expectException(ValidationException::class);
        $this->points->requestRedemption($this->child, 'voucher', 500, null);
    }

    public function test_interest_is_capped_and_paid_once_a_week(): void
    {
        $this->points->credit($this->child, 'vault', 10000, 'module', 'test');
        $this->points->payWeeklyInterest();
        $this->points->payWeeklyInterest();
        $this->assertSame(10050, $this->vault()); // 1% = 100, capped at 50, once
    }

    public function test_goal_lock_bonus_only_when_kept_to_the_end(): void
    {
        $this->points->credit($this->child, 'vault', 1000, 'module', 'test');
        $lock = $this->points->lockGoal($this->child, 'Bicycle', 600);
        $this->assertSame(400, $this->vault());
        $this->travel(29)->days();
        $this->points->matureLocks();
        $this->assertSame(1060, $this->vault());

        $lock2 = $this->points->lockGoal($this->child, 'Book', 100);
        $this->points->breakLock($lock2);
        $this->assertSame(1060, $this->vault());
    }

    public function test_parent_cannot_touch_another_familys_child(): void
    {
        $other = User::create(['name' => 'O', 'email' => 'o@x.test', 'password' => 'password', 'role' => 'parent']);
        $other->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($other)->get(route('parent.children.show', $this->child))->assertNotFound();
    }

    public function test_kid_login_requires_active_subscription(): void
    {
        $this->post(route('kid.login'), ['code' => 'aaa111'])->assertRedirect(route('kid.home'));
        $this->parent->subscription->update(['current_period_end' => now()->subDays(8)]);   // past the 7-day grace period
        $this->post(route('kid.login'), ['code' => 'AAA-111'])->assertSessionHasErrors('code');
    }

    public function test_parent_can_add_children_without_a_plan_limit(): void
    {
        // URS: subscriptions are per child (Module 3), so adding profiles is no longer capped by the family plan.
        $centre = \App\Models\Centre::create(['code' => 'MSK-0009', 'name' => 'C', 'status' => 'active', 'royalty_hq_percent' => 60]);
        $this->parent->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($this->parent);
        foreach (['B', 'C', 'D'] as $name) {
            $this->post(route('parent.children.store'), ['name' => $name, 'dob' => now()->subYears(8)->toDateString(), 'gender' => 'female', 'avatar' => '🐷', 'centre_id' => $centre->id, 'consent' => true])->assertSessionHasNoErrors();
        }
        $this->assertSame(4, $this->parent->children()->count());
    }
}
