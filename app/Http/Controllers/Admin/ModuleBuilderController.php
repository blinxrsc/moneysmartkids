<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LearningModule;
use App\Models\Lesson;
use App\Models\ModuleVersion;
use App\Models\User;
use App\Services\ModuleVersionService;
use App\Services\StaffAccountService;
use App\Support\ModuleContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Module builder (URS FR-011) and versioning workflow (FR-012). HQ (admin) and content
 * managers edit drafts; only HQ publishes, archives and places modules on the journey.
 */
class ModuleBuilderController extends Controller
{
    public function __construct(private ModuleVersionService $versions) {}

    public function index(Request $request)
    {
        $modules = LearningModule::withCount(['lessons', 'questions'])->with(['versions' => fn ($q) => $q->whereIn('status', ModuleVersion::OPEN)])
            ->orderBy('tier')->orderBy('sequence')->orderBy('number')->get();

        return Inertia::render('Admin/Modules', [
            'modules' => $modules->map(fn ($m) => [
                ...$m->only(['id', 'number', 'title', 'emoji', 'tier', 'sequence', 'age_min', 'age_max', 'bonus_points', 'status', 'lessons_count', 'questions_count']),
                'open_version' => ($v = $m->versions->first()) ? ['number' => $v->number, 'status' => $v->status, 'status_label' => ModuleVersion::LABELS[$v->status]] : null,
            ]),
            'tiers' => LearningModule::TIERS,
            'journeyLength' => LearningModule::JOURNEY_LENGTH,
            'games' => collect(ModuleContent::games())->map(fn ($g, $k) => ['key' => $k, 'example' => $g['example']])->values(),
            'inReview' => ModuleVersion::where('status', 'review')->count(),
            'isAdmin' => $request->user()->role === User::ADMIN,
            'contentTeam' => $request->user()->role === User::ADMIN
                ? User::where('role', User::CONTENT)->orderBy('name')->get(['id', 'name', 'email', 'is_active', 'last_login_at']) : [],
        ]);
    }

    /** A new module is an unpublished draft using one of the built-in game engines and its sample content. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:80',
            'tier' => 'required|in:little,smart,young',
            'sequence' => ['required', 'integer', 'min:1', 'max:'.LearningModule::JOURNEY_LENGTH, Rule::unique('learning_modules')->where('tier', $request->input('tier'))],
            'game_key' => 'required|string|in:'.implode(',', array_keys(ModuleContent::games())),
        ], ['sequence.unique' => 'That month already has a module for this age group.']);
        [$min, $max] = ['little' => [5, 7], 'smart' => [8, 10], 'young' => [11, 13]][$data['tier']];
        $slug = Str::slug($data['title']) ?: 'module';
        $base = $slug;
        for ($i = 2; LearningModule::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        $module = LearningModule::create([
            ...$data, 'slug' => $slug, 'number' => (LearningModule::max('number') ?? 0) + 1, 'age_min' => $min, 'age_max' => $max,
            'emoji' => '💡', 'color' => 'brand', 'summary' => '', 'objectives' => [], 'mission' => '', 'home_actions' => [\App\Support\HomeAction::clean(\App\Support\HomeAction::blank())], 'bonus_points' => 100,
            'game_config' => ModuleContent::games()[$data['game_key']]['config'] ?? null, 'is_published' => false, 'status' => 'draft',
        ]);
        $this->versions->startDraft($module, $request->user());
        AuditLog::record('module.created', $module, ['title' => $module->title, 'tier' => $module->tier, 'sequence' => $module->sequence]);

        return redirect()->route('admin.modules.edit', $module)->with('success', 'Draft created. Build the four weeks, then send it for review.');
    }

    public function edit(Request $request, LearningModule $module)
    {
        $this->versions->baseline($module);
        $draft = $this->versions->openVersion($module);

        return Inertia::render('Admin/ModuleBuilder', [
            'module' => [
                ...$module->only(['id', 'number', 'slug', 'tier', 'sequence', 'status', 'published_version_id']),
                'published' => $module->publishedVersion?->content,
                'thumbnail' => $module->thumbnailUrl(),
            ],
            'draft' => $draft ? [...$draft->summary(), 'content' => $draft->content, 'problems' => ModuleContent::publishProblems($draft->content)] : null,
            'versions' => $module->versions()->with(['author:id,name', 'submitter:id,name', 'reviewer:id,name'])->orderByDesc('number')->get()->map->summary(),
            'completions' => $module->progress()->whereNotNull('completed_at')->count(),
            'games' => ModuleContent::games(),
            'tiers' => LearningModule::TIERS,
            'weeks' => LearningModule::WEEKS,
            'audiences' => Lesson::AUDIENCES,
            'types' => ModuleContent::TYPES,
            'colors' => ModuleContent::COLORS,
            'evidenceRules' => \App\Support\HomeAction::EVIDENCE,
            'verificationRules' => \App\Support\HomeAction::VERIFICATION,
            'blankAction' => \App\Support\HomeAction::blank(),
            'takenSequences' => LearningModule::where('tier', $module->tier)->whereKeyNot($module->id)->whereNotNull('sequence')->pluck('title', 'sequence'),
            'storageUrl' => rtrim(Storage::disk('public')->url(''), '/'),
            'isAdmin' => $request->user()->role === User::ADMIN,
        ]);
    }

    public function startDraft(Request $request, LearningModule $module)
    {
        $from = $request->input('from') ? $module->versions()->findOrFail($request->input('from')) : null;
        if ($from && $this->versions->openVersion($module)) {
            return back()->withErrors(['version' => 'Finish or discard the open draft before restoring an earlier version.']);
        }
        $this->versions->startDraft($module, $request->user(), $from);

        return back()->with('success', $from ? "Version {$from->number} copied into a new draft. Check it, then publish it." : 'Draft started. The live module is unchanged until this is published.');
    }

    public function save(Request $request, LearningModule $module, ModuleVersion $version)
    {
        $this->belongs($module, $version);
        $data = $request->validate(ModuleContent::draftRules());
        $content = ModuleContent::clean($data['content']);
        if ($errors = ModuleContent::storyErrors($content)) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }
        $this->versions->save($version, $content);

        return back()->with('success', 'Draft saved.');
    }

    /** Uploads go to the public disk under modules/{id}/; the draft keeps the path. Files are never deleted by edits. */
    public function upload(Request $request, LearningModule $module)
    {
        $data = $request->validate([
            'file' => 'required|file|max:204800|mimes:mp4,mov,webm,jpg,jpeg,png,gif,webp,pdf,mp3,m4a',
            'kind' => 'required|in:lesson,thumbnail',
        ]);
        if ($data['kind'] === 'thumbnail') {
            $request->validate(['file' => 'mimes:jpg,jpeg,png,webp|max:2048']);
        }
        $path = $request->file('file')->store("modules/{$module->id}", 'public');
        $mime = $request->file('file')->getMimeType();

        return response()->json([
            'path' => $path, 'url' => Storage::disk('public')->url($path), 'name' => $request->file('file')->getClientOriginalName(),
            'type' => str_starts_with($mime, 'video/') ? 'video' : (str_starts_with($mime, 'image/') ? 'image' : ($mime === 'application/pdf' ? 'pdf' : (str_starts_with($mime, 'audio/') ? 'audio' : 'video'))),
        ]);
    }

    public function submit(Request $request, LearningModule $module, ModuleVersion $version)
    {
        $this->belongs($module, $version);
        $this->versions->submit($version, $request->user(), $request->validate(['note' => 'nullable|string|max:250'])['note'] ?? null);

        return back()->with('success', 'Sent to HQ for review.');
    }

    public function returnToDraft(Request $request, LearningModule $module, ModuleVersion $version)
    {
        $this->belongs($module, $version);
        $this->versions->returnToDraft($version, $request->user(), $request->validate(['comment' => 'required|string|max:250'])['comment']);

        return back()->with('success', 'Returned to the author with your comment.');
    }

    public function publish(Request $request, LearningModule $module, ModuleVersion $version)
    {
        $this->belongs($module, $version);
        $this->versions->publish($version, $request->user(), $request->validate(['note' => 'nullable|string|max:250'])['note'] ?? null);

        return back()->with('success', "Version {$version->number} is live.")->with('celebrate', true);
    }

    public function discard(Request $request, LearningModule $module, ModuleVersion $version)
    {
        $this->belongs($module, $version);
        $this->versions->discard($version);

        return back()->with('success', 'Draft discarded. The live module is unchanged.');
    }

    /** HQ: where the module sits on the journey. Not versioned: it changes the schedule straight away. */
    public function placement(Request $request, LearningModule $module)
    {
        $data = $request->validate([
            'tier' => 'required|in:little,smart,young',
            'sequence' => ['nullable', 'integer', 'min:1', 'max:'.LearningModule::JOURNEY_LENGTH, Rule::unique('learning_modules')->where('tier', $request->input('tier'))->ignore($module->id)],
        ], ['sequence.unique' => 'That month already has a module for this age group.']);
        $before = $module->only(['tier', 'sequence']);
        $module->update($data);
        AuditLog::record('module.placement', $module, ['from' => $before, 'to' => $data]);

        return back()->with('success', 'Journey placement updated.');
    }

    public function archive(Request $request, LearningModule $module)
    {
        $request->validate(['archived' => 'required|boolean'])['archived'] ? $this->versions->archive($module) : $this->versions->unarchive($module);

        return back()->with('success', $module->fresh()->status === 'archived' ? 'Module archived: removed from journeys. Children\'s progress is kept.' : 'Module restored.');
    }

    public function addContentManager(Request $request, StaffAccountService $staff)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'email' => 'required|email|max:150|unique:users,email']);
        [$user, $temp] = $staff->create(User::CONTENT, $data['name'], $data['email'], null);

        return back()->with('success', "{$user->name} added as a content manager.")->with('tempPassword', ['email' => $user->email, 'password' => $temp]);
    }

    private function belongs(LearningModule $module, ModuleVersion $version): void
    {
        abort_unless($version->learning_module_id === $module->id, 404);
    }
}
