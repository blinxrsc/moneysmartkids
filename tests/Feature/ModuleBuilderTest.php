<?php

namespace Tests\Feature;

use App\Models\LearningModule;
use App\Models\ModuleVersion;
use App\Models\User;
use App\Services\JourneyService;
use App\Services\ModuleVersionService;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** URS Module 5: Module builder (FR-011) and versioning (FR-012). */
class ModuleBuilderTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $writer;

    private LearningModule $module;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModuleSeeder::class);
        $this->admin = User::create(['name' => 'HQ', 'email' => 'hq@x.test', 'password' => 'password', 'role' => User::ADMIN]);
        $this->writer = User::create(['name' => 'Writer', 'email' => 'w@x.test', 'password' => 'password', 'role' => User::CONTENT]);
        $this->module = LearningModule::where('tier', 'little')->where('sequence', 1)->first();
    }

    private function draft(?User $user = null): ModuleVersion
    {
        $this->actingAs($user ?? $this->writer)->post(route('admin.modules.draft', $this->module))->assertSessionHas('success');

        return $this->module->versions()->whereIn('status', ['draft', 'review'])->firstOrFail();
    }

    private function saveDraft(ModuleVersion $v, array $changes, ?User $user = null)
    {
        return $this->actingAs($user ?? $this->writer)->put(route('admin.modules.save', [$this->module, $v]), ['content' => array_replace($v->fresh()->content, $changes)]);
    }

    public function test_seeded_modules_start_with_a_published_version(): void
    {
        $this->assertSame('published', $this->module->publishedVersion->status);
        $this->assertSame($this->module->title, $this->module->publishedVersion->content['title']);
        $this->assertCount($this->module->lessons()->count(), $this->module->publishedVersion->content['lessons']);
    }

    public function test_editing_a_draft_never_changes_the_live_module(): void
    {
        $v = $this->draft();
        $this->saveDraft($v, ['title' => 'Coins & Notes 2.0', 'lessons' => []])->assertSessionHas('success');

        $this->assertSame('Coins & Notes 2.0', $v->fresh()->content['title']);
        $live = $this->module->fresh();
        $this->assertNotSame('Coins & Notes 2.0', $live->title);
        $this->assertGreaterThan(0, $live->lessons()->count());
    }

    public function test_content_manager_sends_for_review_and_hq_publishes(): void
    {
        $v = $this->draft();
        $content = $v->content;
        $content['title'] = 'Coins & Notes (new)';
        $content['lessons'][] = ['week' => 2, 'audience' => 'kid', 'title' => 'New story', 'type' => 'story', 'body' => 'Mubin finds a coin.', 'media_path' => null, 'media_url' => null];
        $this->saveDraft($v, $content);

        $this->actingAs($this->writer)->post(route('admin.modules.submit', [$this->module, $v]), ['note' => 'New story'])->assertSessionHas('success');
        $this->assertSame('review', $v->fresh()->status);
        $this->saveDraft($v, ['title' => 'Sneaky'])->assertSessionHasErrors('version');      // locked while in review

        // Content managers can't publish.
        $this->actingAs($this->writer)->post(route('admin.modules.publish', [$this->module, $v]))->assertRedirect();
        $this->assertSame('review', $v->fresh()->status);

        $old = $this->module->published_version_id;
        $this->actingAs($this->admin)->post(route('admin.modules.publish', [$this->module, $v]))->assertSessionHas('success');
        $live = $this->module->fresh();
        $this->assertSame('Coins & Notes (new)', $live->title);
        $this->assertSame($v->id, $live->published_version_id);
        $this->assertTrue($live->lessons()->where('title', 'New story')->exists());
        $this->assertSame('superseded', ModuleVersion::find($old)->status);
        $this->assertSame('published', $v->fresh()->status);
    }

    public function test_publishing_is_blocked_until_the_checklist_is_done(): void
    {
        $v = $this->draft($this->admin);
        $this->saveDraft($v, ['questions' => [], 'mission' => ''], $this->admin);
        $this->actingAs($this->admin)->post(route('admin.modules.publish', [$this->module, $v]))->assertSessionHasErrors();
        $this->actingAs($this->writer)->post(route('admin.modules.submit', [$this->module, $v]))->assertSessionHasErrors();
        $this->assertSame('draft', $v->fresh()->status);
        $this->assertGreaterThan(0, $this->module->fresh()->questions()->count());
    }

    public function test_hq_can_return_a_version_with_a_comment(): void
    {
        $v = $this->draft();
        $this->actingAs($this->writer)->post(route('admin.modules.submit', [$this->module, $v]));
        $this->actingAs($this->admin)->post(route('admin.modules.return', [$this->module, $v]), ['comment' => ''])->assertSessionHasErrors('comment');
        $this->actingAs($this->admin)->post(route('admin.modules.return', [$this->module, $v]), ['comment' => 'Shorter story, please'])->assertSessionHas('success');
        $this->assertSame('draft', $v->fresh()->status);
        $this->assertSame('Shorter story, please', $v->fresh()->review_comment);
    }

    public function test_children_keep_their_progress_when_a_new_version_goes_live(): void
    {
        $parent = User::create(['name' => 'P', 'email' => 'p@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $child = $parent->children()->create(['name' => 'Aina', 'age' => 6, 'access_code' => 'AIN-001']);
        $child->progress()->create(['learning_module_id' => $this->module->id, 'module_version_id' => $this->module->published_version_id, 'lesson_done_at' => now(), 'game_done_at' => now(), 'quiz_score' => 3, 'completed_at' => now()]);

        $v = $this->draft($this->admin);
        $this->saveDraft($v, ['title' => 'Version two'], $this->admin);
        $this->actingAs($this->admin)->post(route('admin.modules.publish', [$this->module, $v]));

        $p = $child->progress()->first();
        $this->assertNotNull($p->completed_at);
        $this->assertSame(1, ModuleVersion::find($p->module_version_id)->number);   // finished on version 1
    }

    public function test_an_earlier_version_can_be_restored(): void
    {
        $v1 = $this->module->publishedVersion;
        $v = $this->draft($this->admin);
        $this->saveDraft($v, ['title' => 'Version two'], $this->admin);
        $this->actingAs($this->admin)->post(route('admin.modules.publish', [$this->module, $v]));

        $this->actingAs($this->admin)->post(route('admin.modules.draft', $this->module), ['from' => $v1->id])->assertSessionHas('success');
        $restored = $this->module->versions()->where('status', 'draft')->first();
        $this->assertSame($v1->content['title'], $restored->content['title']);
        $this->assertSame(3, $restored->number);
        $this->actingAs($this->admin)->post(route('admin.modules.draft', $this->module), ['from' => $v1->id])->assertSessionHasErrors('version');   // one open draft at a time
    }

    public function test_archived_modules_leave_journeys_but_keep_history(): void
    {
        $this->actingAs($this->admin)->put(route('admin.modules.archive', $this->module), ['archived' => true])->assertSessionHas('success');
        $this->assertSame('archived', $this->module->fresh()->status);
        $this->assertFalse(app(JourneyService::class)->modulesFor('little')->contains('id', $this->module->id));

        $this->actingAs($this->admin)->put(route('admin.modules.archive', $this->module), ['archived' => false]);
        $this->assertSame('published', $this->module->fresh()->status);
        $this->assertTrue(app(JourneyService::class)->modulesFor('little')->contains('id', $this->module->id));
    }

    public function test_uploads_are_checked_and_stored_per_module(): void
    {
        Storage::fake('public');
        $res = $this->actingAs($this->writer)->post(route('admin.modules.upload', $this->module), ['file' => UploadedFile::fake()->create('guide.pdf', 300, 'application/pdf'), 'kind' => 'lesson'])->assertOk();
        $this->assertStringStartsWith("modules/{$this->module->id}/", $res->json('path'));
        Storage::disk('public')->assertExists($res->json('path'));

        $this->actingAs($this->writer)->post(route('admin.modules.upload', $this->module), ['file' => UploadedFile::fake()->create('virus.exe', 10), 'kind' => 'lesson'])->assertSessionHasErrors('file');
        $this->actingAs($this->writer)->post(route('admin.modules.upload', $this->module), ['file' => UploadedFile::fake()->create('big.pdf', 3000, 'application/pdf'), 'kind' => 'thumbnail'])->assertSessionHasErrors('file');
    }

    public function test_a_draft_cannot_point_at_files_outside_the_module_folder(): void
    {
        $v = $this->draft();
        $lessons = $v->content['lessons'];
        $lessons[0]['type'] = 'pdf';
        $lessons[0]['media_path'] = '../../.env';
        $this->saveDraft($v, ['lessons' => $lessons])->assertSessionHasErrors('content.lessons.0.media_path');
    }

    public function test_only_hq_moves_a_module_on_the_journey(): void
    {
        $this->actingAs($this->writer)->put(route('admin.modules.placement', $this->module), ['tier' => 'little', 'sequence' => 9])->assertRedirect();
        $this->assertSame(1, $this->module->fresh()->sequence);
        $this->actingAs($this->admin)->put(route('admin.modules.placement', $this->module), ['tier' => 'little', 'sequence' => 2])->assertSessionHasErrors('sequence');
        $this->actingAs($this->admin)->put(route('admin.modules.placement', $this->module), ['tier' => 'little', 'sequence' => 9])->assertSessionHas('success');
        $this->assertSame(9, $this->module->fresh()->sequence);
    }

    public function test_new_modules_start_as_drafts_children_cannot_see(): void
    {
        $this->actingAs($this->writer)->post(route('admin.modules.store'), ['title' => 'Budget Boss', 'tier' => 'little', 'sequence' => 4, 'game_key' => 'swipe-it'])->assertRedirect();
        $m = LearningModule::where('title', 'Budget Boss')->first();
        $this->assertSame('draft', $m->status);
        $this->assertFalse($m->is_published);
        $this->assertSame('draft', $m->versions()->first()->status);
        $this->assertNotEmpty($m->versions()->first()->content['game_config']);
        $this->assertFalse(app(JourneyService::class)->modulesFor('little')->contains('id', $m->id));
    }

    public function test_hq_adds_content_managers_who_only_see_modules(): void
    {
        $this->actingAs($this->admin)->post(route('admin.modules.team'), ['name' => 'Siti', 'email' => 'siti@x.test'])->assertSessionHas('tempPassword');
        $siti = User::where('email', 'siti@x.test')->first();
        $this->assertSame(User::CONTENT, $siti->role);
        $this->assertSame('admin.modules', $siti->homeRoute());
        $this->actingAs($this->writer)->get(route('admin.modules'))->assertOk();
        $this->actingAs($this->writer)->get(route('admin.dashboard'))->assertRedirect();
        $this->actingAs($this->writer)->get(route('admin.modules.edit', $this->module))->assertOk()->assertInertia(fn ($p) => $p->component('Admin/ModuleBuilder')->where('isAdmin', false));
    }
}
