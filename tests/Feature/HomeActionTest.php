<?php

namespace Tests\Feature;

use App\Models\Centre;
use App\Models\Child;
use App\Models\HomeActionAssignment;
use App\Models\LearningModule;
use App\Models\Plan;
use App\Models\User;
use App\Services\HomeActionService;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** URS Module 7: Home action engine (FR-015 builder, FR-016 workflow). */
class HomeActionTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private User $teacher;

    private User $admin;

    private Child $child;

    private LearningModule $m1;   // month 1: photo or note, parent then teacher

    private LearningModule $m2;   // month 2: note, parent only

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([ModuleSeeder::class, PlanSeeder::class]);
        $this->admin = User::create(['name' => 'HQ', 'email' => 'hq@x.test', 'password' => 'password', 'role' => User::ADMIN]);
        $owner = User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'password', 'role' => User::LICENSEE]);
        $centre = Centre::create(['code' => 'MSK-0001', 'name' => 'Cerdik', 'status' => 'active', 'owner_id' => $owner->id, 'royalty_hq_percent' => 60]);
        $this->teacher = User::create(['name' => 'Cikgu', 'email' => 't@x.test', 'password' => 'password', 'role' => User::TEACHER, 'centre_id' => $centre->id]);
        $cohort = $centre->cohorts()->create(['name' => 'Little', 'intake_month' => now()->subMonths(2)->startOfMonth(), 'age_group' => 'little', 'status' => 'active']);
        $cohort->teachers()->attach($this->teacher->id, ['role' => 'lead']);
        $this->parent = User::create(['name' => 'P', 'email' => 'p@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $this->parent->forceFill(['email_verified_at' => now()])->save();
        $this->child = $this->parent->children()->create(['name' => 'Aina', 'age' => 6, 'age_group' => 'little', 'access_code' => 'AIN-001', 'centre_id' => $centre->id, 'cohort_id' => $cohort->id]);
        $this->child->subscription()->create(['user_id' => $this->parent->id, 'plan_id' => Plan::where('slug', 'annual')->value('id'), 'status' => 'active', 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);
        $this->m1 = LearningModule::where('tier', 'little')->where('sequence', 1)->first();
        $this->m2 = LearningModule::where('tier', 'little')->where('sequence', 2)->first();
    }

    private function assignment(LearningModule $m): HomeActionAssignment
    {
        app(HomeActionService::class)->sync($this->child);

        return HomeActionAssignment::where('child_id', $this->child->id)->where('learning_module_id', $m->id)->firstOrFail();
    }

    private function kid()
    {
        return $this->withSession(['child_id' => $this->child->id]);
    }

    private function tickAll(HomeActionAssignment $a): void
    {
        foreach (array_keys($a->action['checklist']) as $i) {
            $this->kid()->post(route('kid.home-actions.toggle', $a), ['index' => $i, 'done' => true])->assertRedirect();
        }
    }

    public function test_actions_are_assigned_when_their_week_opens_with_a_due_date(): void
    {
        $actions = app(HomeActionService::class)->sync($this->child);
        $this->assertCount(3, $actions);            // the cohort started two months ago: months 1–3 have begun
        $a = $this->assignment($this->m1);
        $this->assertSame('assigned', $a->status);
        $this->assertSame('Home mission', $a->action['title']);
        $this->assertSame(now()->subMonths(2)->startOfMonth()->addDays(7 + 7)->toDateString(), $a->due_on->toDateString());
        $this->assertCount(3, app(HomeActionService::class)->sync($this->child));    // no duplicates
    }

    public function test_full_flow_with_photo_parent_and_teacher_pays_points_once(): void
    {
        $a = $this->assignment($this->m1);
        $this->kid()->post(route('kid.home-actions.submit', $a), ['note' => 'Done'])->assertSessionHasErrors('checklist');
        $this->tickAll($a);
        $this->assertSame('in_progress', $a->fresh()->status);
        $this->kid()->post(route('kid.home-actions.submit', $a), [])->assertSessionHasErrors('evidence');      // photo or note needed
        $this->kid()->post(route('kid.home-actions.submit', $a), ['photo' => UploadedFile::fake()->image('coins.jpg')])->assertSessionHas('success');
        $a->refresh();
        $this->assertSame('submitted', $a->status);
        Storage::disk('local')->assertExists($a->evidence_path);
        $this->assertStringStartsWith("home-actions/{$this->child->id}/", $a->evidence_path);

        $before = $this->child->fresh()->balances()['pocket'];
        $this->actingAs($this->parent)->post(route('parent.home-actions.verify', $a))->assertSessionHas('success');
        $this->assertSame('parent_verified', $a->fresh()->status);
        $this->assertSame($before, $this->child->fresh()->balances()['pocket']);     // not yet: the teacher reviews first

        $this->actingAs($this->teacher)->post(route('home-actions.approve', $a), ['comment' => 'Lovely sorting!'])->assertSessionHas('success');
        $a->refresh();
        $this->assertSame('completed', $a->status);
        $this->assertNotNull($a->teacher_reviewed_at);
        $this->assertSame(50, $a->points_awarded);
        $this->assertSame($before + 50, $this->child->fresh()->balances()['pocket']);

        $this->actingAs($this->teacher)->post(route('home-actions.approve', $a))->assertSessionHasErrors('status');
        $this->assertSame($before + 50, $this->child->fresh()->balances()['pocket']);
        $this->assertSame(['assigned', 'in_progress', 'submitted', 'parent_verified', 'teacher_reviewed', 'completed'], array_column($a->timeline(), 'key'));
    }

    public function test_parent_only_actions_complete_when_the_parent_confirms(): void
    {
        $a = $this->assignment($this->m2);
        $this->tickAll($a);
        $this->kid()->post(route('kid.home-actions.submit', $a), ['note' => 'I counted RM3.40']);
        $this->actingAs($this->parent)->post(route('parent.home-actions.verify', $a));
        $this->assertSame('completed', $a->fresh()->status);
        $this->assertNull($a->fresh()->teacher_reviewed_at);
    }

    public function test_parent_or_teacher_can_send_it_back_with_a_comment(): void
    {
        $a = $this->assignment($this->m1);
        $this->tickAll($a);
        $this->kid()->post(route('kid.home-actions.submit', $a), ['note' => 'done']);
        $this->actingAs($this->parent)->post(route('parent.home-actions.return', $a), ['comment' => ''])->assertSessionHasErrors('comment');
        $this->actingAs($this->parent)->post(route('parent.home-actions.return', $a), ['comment' => 'Show me the jars too'])->assertSessionHas('success');
        $a->refresh();
        $this->assertSame('in_progress', $a->status);
        $this->assertSame('parent', $a->returned_by);

        $this->kid()->post(route('kid.home-actions.submit', $a), ['note' => 'with jars']);
        $this->actingAs($this->parent)->post(route('parent.home-actions.verify', $a));
        $this->actingAs($this->teacher)->post(route('home-actions.send-back', $a), ['comment' => 'Add the Share jar'])->assertSessionHas('success');
        $this->assertSame('in_progress', $a->fresh()->status);
        $this->assertSame('teacher', $a->fresh()->returned_by);
        $this->assertNull($a->fresh()->parent_verified_at);
    }

    public function test_without_a_teacher_the_parent_confirmation_completes_it(): void
    {
        $this->child->update(['cohort_id' => null]);
        $this->child->forceFill(['created_at' => now()->subMonths(2)])->save();
        $a = $this->assignment($this->m1);
        $this->tickAll($a);
        $this->kid()->post(route('kid.home-actions.submit', $a), ['note' => 'done']);
        $this->actingAs($this->parent)->post(route('parent.home-actions.verify', $a));
        $this->assertSame('completed', $a->fresh()->status);
    }

    public function test_only_the_right_people_can_act_or_see_the_photo(): void
    {
        $a = $this->assignment($this->m1);
        $this->tickAll($a);
        $this->kid()->post(route('kid.home-actions.submit', $a), ['photo' => UploadedFile::fake()->image('p.jpg')]);

        $otherParent = User::create(['name' => 'X', 'email' => 'x@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $otherParent->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($otherParent)->post(route('parent.home-actions.verify', $a))->assertNotFound();
        $this->actingAs($otherParent)->get(route('home-actions.evidence', $a))->assertNotFound();
        $otherTeacher = User::create(['name' => 'T2', 'email' => 't2@x.test', 'password' => 'password', 'role' => User::TEACHER]);
        $this->actingAs($otherTeacher)->get(route('home-actions.evidence', $a))->assertNotFound();

        $this->actingAs($this->parent)->get(route('home-actions.evidence', $a))->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->teacher)->get(route('home-actions.evidence', $a))->assertOk();
        $this->actingAs($this->admin)->get(route('home-actions.evidence', $a))->assertOk();

        $this->actingAs($this->parent)->post(route('parent.home-actions.verify', $a));
        $this->actingAs($otherTeacher)->post(route('home-actions.approve', $a))->assertForbidden();

        $otherKid = $this->parent->children()->create(['name' => 'Ben', 'age' => 6, 'access_code' => 'BEN-001']);
        $otherKid->subscription()->create(['user_id' => $this->parent->id, 'plan_id' => Plan::where('slug', 'annual')->value('id'), 'status' => 'active', 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);
        $this->withSession(['child_id' => $otherKid->id])->post(route('kid.home-actions.toggle', $a), ['index' => 0, 'done' => false])->assertNotFound();
        $this->kid()->post(route('kid.home-actions.submit', $a), ['photo' => UploadedFile::fake()->create('virus.php', 5)])->assertSessionHasErrors('photo');
    }

    public function test_photos_are_deleted_after_the_retention_period(): void
    {
        $a = $this->assignment($this->m2);
        $a->update(['status' => 'completed', 'completed_at' => now()->subDays(200), 'evidence_path' => 'home-actions/1/old.jpg']);
        Storage::disk('local')->put('home-actions/1/old.jpg', 'x');
        $this->artisan('msk:prune-evidence')->assertSuccessful();
        Storage::disk('local')->assertMissing('home-actions/1/old.jpg');
        $this->assertNotNull($a->fresh()->evidence_deleted_at);
    }

    public function test_dashboards_show_what_needs_checking(): void
    {
        $a = $this->assignment($this->m1);
        $this->tickAll($a);
        $this->kid()->post(route('kid.home-actions.submit', $a), ['note' => 'done']);
        $this->actingAs($this->parent)->get(route('parent.dashboard'))->assertInertia(fn ($p) => $p->has('homeActions', 1)->where('homeActions.0.status', 'submitted'));
        $this->actingAs($this->parent)->post(route('parent.home-actions.verify', $a));
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertInertia(fn ($p) => $p->has('reviews', 1)->where('cohorts.0.students.0.home_actions.parent_verified', 1));
        $this->kid()->get(route('kid.module', $this->m1->slug))->assertInertia(fn ($p) => $p->where('homeActions.0.status', 'parent_verified'));
    }

    public function test_hq_builds_home_actions_in_the_module_builder(): void
    {
        $this->actingAs($this->admin)->post(route('admin.modules.draft', $this->m2));
        $v = $this->m2->versions()->where('status', 'draft')->first();
        $content = $v->content;
        $content['home_actions'][] = ['week' => 3, 'title' => 'Price hunt', 'objective' => 'Compare prices', 'instructions' => 'Find two prices for milk at the shop.', 'due_days' => 5,
            'checklist' => ['Visit a shop', 'Write two prices'], 'evidence' => 'photo', 'verification' => 'parent_teacher', 'points' => 80];
        $this->actingAs($this->admin)->put(route('admin.modules.save', [$this->m2, $v]), ['content' => $content])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.modules.publish', [$this->m2, $v]))->assertSessionHas('success');
        $live = $this->m2->fresh()->home_actions;
        $this->assertCount(2, $live);
        $this->assertSame('Price hunt', $live[1]['title']);
        $this->assertTrue(\Illuminate\Support\Str::isUuid($live[1]['uid']));
        $this->assertSame($v->content['home_actions'][0]['uid'], $live[0]['uid']);     // existing assignments stay linked

        $bad = $content;
        $bad['home_actions'][0]['evidence'] = 'video';
        $this->actingAs($this->admin)->post(route('admin.modules.draft', $this->m2));
        $v2 = $this->m2->versions()->where('status', 'draft')->first();
        $this->actingAs($this->admin)->put(route('admin.modules.save', [$this->m2, $v2]), ['content' => $bad])->assertSessionHasErrors('content.home_actions.0.evidence');
    }
}
