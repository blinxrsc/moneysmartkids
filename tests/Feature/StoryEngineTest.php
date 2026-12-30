<?php

namespace Tests\Feature;

use App\Models\Child;
use App\Models\LearningModule;
use App\Models\Lesson;
use App\Models\Plan;
use App\Models\StoryProgress;
use App\Models\User;
use App\Support\Story;
use Database\Seeders\ModuleSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** URS Module 6: Story engine (FR-013 story builder, FR-014 student story journey). */
class StoryEngineTest extends TestCase
{
    use RefreshDatabase;

    private Child $child;

    private LearningModule $module;

    private Lesson $story;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([ModuleSeeder::class, PlanSeeder::class]);
        $this->admin = User::create(['name' => 'HQ', 'email' => 'hq@x.test', 'password' => 'password', 'role' => User::ADMIN]);
        $parent = User::create(['name' => 'P', 'email' => 'p@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $parent->forceFill(['email_verified_at' => now()])->save();
        $this->child = $parent->children()->create(['name' => 'Aina', 'age' => 6, 'access_code' => 'AIN-001']);
        $this->child->forceFill(['created_at' => now()->subMonths(3)])->save();      // personal journey: months 1–3 open
        $this->child->subscription()->create(['user_id' => $parent->id, 'plan_id' => Plan::where('slug', 'annual')->value('id'), 'status' => 'active', 'current_period_start' => now(), 'current_period_end' => now()->addYear()]);
        $this->module = LearningModule::where('tier', 'little')->where('sequence', 1)->first();
        $this->story = $this->module->lessons()->where('type', 'interactive')->first();
    }

    private function step(string $action, ?int $option = null)
    {
        return $this->withSession(['child_id' => $this->child->id])->postJson(route('kid.module.story', [$this->module, $this->story->uid]), ['action' => $action, 'option' => $option]);
    }

    public function test_the_sample_story_is_valid_and_broken_ones_are_caught(): void
    {
        $this->assertSame([], Story::structureErrors($this->story->story));
        $this->assertSame([], Story::publishProblems($this->story->story, 'x'));

        $broken = $this->story->story;
        $broken['scenes'][0]['next'] = 'nowhere';
        $broken['scenes'][1]['id'] = 's1';
        $errors = Story::structureErrors($broken);
        $this->assertContains('Two scenes have the same id.', $errors);
        $this->assertNotEmpty(array_filter($errors, fn ($e) => str_contains($e, "doesn't exist")));

        $unfinished = $this->story->story;
        $unfinished['scenes'][2]['options'] = array_map(fn ($o) => [...$o, 'correct' => false], $unfinished['scenes'][2]['options']);
        $unfinished['scenes'][] = ['id' => 'lonely', 'kind' => 'narration', 'text' => 'Nobody comes here', 'next' => 's1'];
        $problems = implode(' ', Story::publishProblems($unfinished, 'Test'));
        $this->assertStringContainsString('mark at least one correct answer', $problems);
        $this->assertStringContainsString("can't be reached: lonely", $problems);
    }

    public function test_children_never_receive_the_answers(): void
    {
        $this->withSession(['child_id' => $this->child->id])->get(route('kid.module', $this->module->slug))->assertOk()
            ->assertInertia(fn ($page) => $page->where('module.lessons', function ($lessons) {
                $story = collect($lessons)->firstWhere('type', 'interactive');
                $json = json_encode($story['story']);

                return $story && ! str_contains($json, 'correct') && ! str_contains($json, 'feedback') && $story['storyState']['scene_id'] === 's1';
            }));
    }

    public function test_a_child_plays_through_retries_and_gets_scored_on_first_tries(): void
    {
        $this->step('next')->assertOk()->assertJsonPath('state.scene_id', 's2');
        $this->step('next')->assertJsonPath('state.scene_id', 'q1');
        $this->step('next')->assertStatus(422);                                     // must answer first
        $this->step('answer', 1)->assertJsonPath('feedback.correct', false)->assertJsonPath('state.answered.can_continue', false);
        $this->step('answer', 0)->assertJsonPath('feedback.correct', true)->assertJsonPath('feedback.text', 'Yes! 5 − 2 − 1 = 2.');
        $this->step('next')->assertJsonPath('state.scene_id', 'c1');
        $this->step('choose', 1)->assertJsonPath('state.scene_id', 's3')->assertJsonPath('feedback.text', 'Great saving! 🐷');
        $this->step('next')->assertJsonPath('state.scene_id', 'q2');
        $this->step('answer', 0)->assertJsonPath('feedback.correct', true);
        $res = $this->step('next')->assertJsonPath('state.scene_id', 'end_good')->assertJsonPath('state.ended', true);
        $this->assertSame(50, $res->json('state.score'));                          // 1 of 2 right first time
        $this->assertNotNull(StoryProgress::first()->completed_at);
        $this->assertSame(['s1', 's2', 'q1', 'c1', 's3', 'q2', 'end_good'], StoryProgress::first()->path);
    }

    public function test_two_wrong_tries_reveal_the_answer_and_let_the_child_carry_on(): void
    {
        $this->step('next'); $this->step('next');
        $this->step('answer', 1);
        $this->step('answer', 2)->assertJsonPath('feedback.reveal', [0])->assertJsonPath('state.answered.can_continue', true);
        $this->step('next')->assertJsonPath('state.scene_id', 'c1');
    }

    public function test_progress_is_saved_so_the_child_can_resume_and_replay(): void
    {
        $this->step('next'); $this->step('next');
        $this->withSession(['child_id' => $this->child->id])->get(route('kid.module', $this->module->slug))
            ->assertInertia(fn ($page) => $page->where('module.lessons', fn ($l) => collect($l)->firstWhere('type', 'interactive')['storyState']['scene_id'] === 'q1'));

        // The other branch ends the story too; replaying keeps the best score.
        $this->step('answer', 0); $this->step('next');
        $this->step('choose', 0)->assertJsonPath('state.scene_id', 'end_spend')->assertJsonPath('state.score', 100);
        $this->step('restart')->assertJsonPath('state.scene_id', 's1')->assertJsonPath('state.best_score', 100)->assertJsonPath('state.plays', 2);
    }

    public function test_moves_that_dont_fit_the_scene_are_refused(): void
    {
        $this->step('choose', 0)->assertStatus(422);       // s1 is narration
        $this->step('answer', 0)->assertStatus(422);
        $this->step('fly')->assertStatus(422);
        $this->withSession(['child_id' => $this->child->id])->postJson(route('kid.module.story', [$this->module, '00000000-0000-0000-0000-000000000000']), ['action' => 'next'])->assertNotFound();
    }

    public function test_the_story_must_be_finished_before_the_lesson_counts(): void
    {
        $this->withSession(['child_id' => $this->child->id])->post(route('kid.module.lesson', $this->module))->assertSessionHas('success', 'Finish the story first! 📖');
        $this->assertNull($this->child->progress()->first()?->lesson_done_at);
        foreach ([['next'], ['next'], ['answer', 0], ['next'], ['choose', 0]] as $s) {
            $this->step(...$s);
        }
        $this->withSession(['child_id' => $this->child->id])->post(route('kid.module.lesson', $this->module));
        $this->assertNotNull($this->child->progress()->first()->lesson_done_at);
    }

    public function test_a_story_that_has_not_opened_is_locked(): void
    {
        $this->child->forceFill(['created_at' => now()->subDays(2)])->save();     // week 1 of month 1
        $this->step('next')->assertForbidden();
    }

    public function test_saved_places_survive_a_new_version(): void
    {
        $this->step('next'); $this->step('next');        // at q1
        $draft = $this->actingAs($this->admin)->post(route('admin.modules.draft', $this->module))->assertSessionHas('success');
        $v = $this->module->versions()->where('status', 'draft')->first();
        $content = $v->content;
        $content['title'] = 'What is Money? v2';
        $this->actingAs($this->admin)->put(route('admin.modules.save', [$this->module, $v]), ['content' => $content])->assertSessionHas('success');
        $this->actingAs($this->admin)->post(route('admin.modules.publish', [$this->module, $v]))->assertSessionHas('success');

        $this->assertSame($this->story->uid, $this->module->lessons()->where('type', 'interactive')->value('uid'));
        $this->step('answer', 0)->assertOk()->assertJsonPath('state.scene_id', 'q1');
    }

    public function test_the_builder_refuses_a_broken_story(): void
    {
        $this->actingAs($this->admin)->post(route('admin.modules.draft', $this->module));
        $v = $this->module->versions()->where('status', 'draft')->first();
        $content = $v->content;
        $i = collect($content['lessons'])->search(fn ($l) => $l['type'] === 'interactive');
        $content['lessons'][$i]['story']['scenes'][0]['next'] = 'nowhere';
        $this->actingAs($this->admin)->put(route('admin.modules.save', [$this->module, $v]), ['content' => $content])->assertSessionHasErrors("content.lessons.{$i}.story.0");

        $content['lessons'][$i]['story']['scenes'][0]['next'] = 's2';
        $content['lessons'][$i]['story']['scenes'][0]['text'] = 'Changed narration';
        $this->actingAs($this->admin)->put(route('admin.modules.save', [$this->module, $v]), ['content' => $content])->assertSessionHas('success');
        $saved = $v->fresh()->content['lessons'][$i];
        $this->assertSame($this->story->uid, $saved['uid']);
        $this->assertSame('Changed narration', $saved['story']['scenes'][0]['text']);
    }
}
