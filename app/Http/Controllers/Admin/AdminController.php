<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Child;
use App\Models\GoldPrice;
use App\Models\LearningModule;
use App\Models\Lesson;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\PointTransaction;
use App\Models\Redemption;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PointsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class AdminController extends Controller
{
    public function dashboard()
    {
        Redemption::where('status', 'cooling_off')->where('cooling_ends_at', '<=', now())->update(['status' => 'awaiting_parent']);
        $activeSubs = Subscription::with('plan')->get()->filter->grantsAccess();

        $centres = \App\Models\Centre::all();

        return Inertia::render('Admin/Dashboard', [
            'stats' => [
                'centres_active' => $centres->filter(fn ($c) => $c->effectiveStatus() === 'active')->count(),
                'centres_pending' => $centres->where('status', 'pending')->count(),
                'centres_expiring' => $centres->filter->expiryWarning()->count(),
                'licence_outstanding' => \App\Models\LicenceFee::where('status', 'unpaid')->sum('amount_cents') / 100,
                'parents' => User::where('role', 'parent')->count(),
                'children' => Child::count(),
                'active_subscriptions' => $activeSubs->filter(fn ($s) => $s->effectiveStatus() !== 'trialing')->count(),
                'trials' => $activeSubs->filter(fn ($s) => $s->effectiveStatus() === 'trialing')->count(),
                'in_grace' => $activeSubs->filter(fn ($s) => $s->effectiveStatus() === 'grace')->count(),
                'revenue_month' => Payment::where('status', 'paid')->where('paid_at', '>=', now()->startOfMonth())->sum('amount_cents') / 100,
                'modules_completed' => \App\Models\ModuleProgress::whereNotNull('completed_at')->count(),
                // Liability: points that could still become payouts.
                'points_outstanding' => (int) PointTransaction::whereIn('bucket', ['pocket', 'vault', 'locked', 'held'])->sum('amount'),
                'to_pay_out' => Redemption::where('status', 'approved')->count(),
                'to_pay_out_rm' => (float) Redemption::where('status', 'approved')->sum('rm_value'),
                'paid_out_rm' => (float) Redemption::where('status', 'fulfilled')->sum('rm_value'),
            ],
            'pointsPerRm' => Setting::get('points_per_rm'),
        ]);
    }

    // ------------------------------------------------------------ content

    public function modules()
    {
        return Inertia::render('Admin/Modules', [
            'modules' => LearningModule::withCount(['lessons', 'questions'])->orderBy('tier')->orderBy('sequence')->orderBy('number')->get(),
            'tiers' => LearningModule::TIERS,
            'journeyLength' => LearningModule::JOURNEY_LENGTH,
            'games' => LearningModule::orderBy('number')->get(['game_key', 'title'])->unique('game_key')->values()->map(fn ($m) => ['key' => $m->game_key, 'example' => $m->title]),
        ]);
    }

    /** A new module starts as an unpublished draft, using one of the built-in game engines with its sample content. */
    public function storeModule(Request $request)
    {
        $data = $request->validate([
            'title' => 'required|string|max:80',
            'tier' => 'required|in:little,smart,young',
            'sequence' => ['required', 'integer', 'min:1', 'max:'.LearningModule::JOURNEY_LENGTH,
                \Illuminate\Validation\Rule::unique('learning_modules')->where('tier', $request->input('tier'))],
            'game_key' => 'required|string|in:'.LearningModule::distinct()->pluck('game_key')->implode(','),
        ], ['sequence.unique' => 'That month already has a module for this age group.']);
        $template = LearningModule::where('game_key', $data['game_key'])->orderBy('number')->first();
        [$min, $max] = ['little' => [5, 7], 'smart' => [8, 10], 'young' => [11, 13]][$data['tier']];
        $slug = \Illuminate\Support\Str::slug($data['title']) ?: 'module';
        $base = $slug;
        for ($i = 2; LearningModule::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }
        $module = LearningModule::create([
            ...$data, 'slug' => $slug, 'number' => (LearningModule::max('number') ?? 0) + 1,
            'age_min' => $min, 'age_max' => $max, 'emoji' => '💡', 'color' => $template?->color ?? 'brand',
            'summary' => 'Describe this module in one or two sentences.', 'objectives' => ['By the end, the child can…'],
            'mission' => 'Write one home action a parent can confirm.', 'bonus_points' => 100,
            'game_config' => $template?->game_config, 'is_published' => false,
        ]);
        \App\Models\AuditLog::record('module.created', $module, ['title' => $module->title, 'tier' => $module->tier, 'sequence' => $module->sequence]);

        return redirect()->route('admin.modules.edit', $module)->with('success', 'Draft module created. Add its content, then publish it.');
    }

    public function editModule(LearningModule $module)
    {
        return Inertia::render('Admin/ModuleEdit', [
            'module' => $module->load(['lessons' => fn ($q) => $q->orderBy('week')->orderBy('sort'), 'questions']),
            'tiers' => LearningModule::TIERS,
            'weeks' => LearningModule::WEEKS,
            'audiences' => \App\Models\Lesson::AUDIENCES,
            'takenSequences' => LearningModule::where('tier', $module->tier)->whereKeyNot($module->id)->whereNotNull('sequence')->pluck('title', 'sequence'),
        ]);
    }

    public function updateModule(Request $request, LearningModule $module)
    {
        $data = $request->validate([
            'title' => 'required|string|max:80',
            'emoji' => 'required|string|max:8',
            'summary' => 'required|string|max:500',
            'objectives' => 'required|array|min:1',
            'objectives.*' => 'required|string|max:200',
            'mission' => 'required|string|max:300',
            'bonus_points' => 'required|integer|min:0|max:5000',
            'age_min' => 'required|integer|min:5|max:13',
            'age_max' => 'required|integer|min:5|max:13|gte:age_min',
            'tier' => 'required|in:little,smart,young',
            'sequence' => ['nullable', 'integer', 'min:1', 'max:'.LearningModule::JOURNEY_LENGTH,
                \Illuminate\Validation\Rule::unique('learning_modules')->where('tier', $request->input('tier'))->ignore($module->id)],
            'week_notes' => 'nullable|array',
            'week_notes.*' => 'nullable|string|max:500',
            'is_published' => 'boolean',
            'game_config' => 'nullable|json',
        ]);
        if (isset($data['game_config'])) {
            $data['game_config'] = json_decode($data['game_config'], true);
        }
        if (isset($data['week_notes'])) {
            $data['week_notes'] = collect($data['week_notes'])->only([1, 2, 3, 4])->map(fn ($v) => trim((string) $v))->filter()->all() ?: null;
        }
        $module->update($data);

        return back()->with('success', 'Module saved.');
    }

    public function addLesson(Request $request, LearningModule $module)
    {
        $data = $request->validate([
            'title' => 'required|string|max:120',
            'type' => 'required|in:story,video,image,pdf',
            'week' => 'required|integer|between:1,4',
            'audience' => 'required|in:'.implode(',', array_keys(\App\Models\Lesson::AUDIENCES)),
            'body' => 'nullable|string|max:5000',
            'media_url' => 'nullable|url|max:500',
            'file' => 'nullable|file|max:204800|mimes:mp4,webm,mov,jpg,jpeg,png,gif,webp,pdf,mp3',
        ]);
        $lesson = $module->lessons()->make(collect($data)->except('file')->all());
        if ($request->hasFile('file')) {
            $lesson->media_path = $request->file('file')->store("modules/{$module->slug}", 'public');
        }
        $lesson->sort = ($module->lessons()->max('sort') ?? 0) + 1;
        $lesson->save();

        return back()->with('success', 'Content uploaded.');
    }

    public function deleteLesson(Lesson $lesson)
    {
        if ($lesson->media_path) {
            Storage::disk('public')->delete($lesson->media_path);
        }
        $lesson->delete();

        return back()->with('success', 'Lesson removed.');
    }

    public function updateQuiz(Request $request, LearningModule $module)
    {
        $data = $request->validate([
            'questions' => 'required|array|min:1|max:10',
            'questions.*.question' => 'required|string|max:300',
            'questions.*.options' => 'required|array|min:2|max:4',
            'questions.*.options.*' => 'required|string|max:120',
            'questions.*.correct_index' => 'required|integer|min:0|max:3',
            'questions.*.explanation' => 'nullable|string|max:300',
        ]);
        $module->questions()->delete();
        foreach ($data['questions'] as $i => $q) {
            $module->questions()->create([...$q, 'sort' => $i]);
        }

        return back()->with('success', 'Quiz saved.');
    }

    // ------------------------------------------------------------ payouts

    public function redemptions(Request $request)
    {
        $status = $request->query('status', 'approved');

        return Inertia::render('Admin/Redemptions', [
            'status' => $status,
            'counts' => Redemption::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
            'redemptions' => Redemption::with('child.parent')->where('status', $status)->oldest()->limit(200)->get()->map(fn ($r) => [
                ...$r->toArrayForUi(),
                'parent' => ['name' => $r->child->parent->name, 'email' => $r->child->parent->email, 'phone' => $r->child->parent->phone],
                'payout_details' => $r->payout_details,
            ]),
        ]);
    }

    public function fulfil(Request $request, Redemption $redemption, PointsService $points)
    {
        $ref = $request->validate(['payout_reference' => 'required|string|max:120'])['payout_reference'];
        $points->fulfilRedemption($redemption, $ref);

        return back()->with('success', 'Marked as paid out.');
    }

    // ------------------------------------------------------------ settings

    public function settings()
    {
        return Inertia::render('Admin/Settings', [
            'settings' => Setting::all_(),
            'plans' => Plan::orderBy('sort')->get(),
            'goldPrices' => GoldPrice::orderByDesc('price_date')->limit(10)->get(),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $rules = collect(Setting::DEFAULTS)->mapWithKeys(fn ($m, $k) => ["settings.$k" => 'sometimes|integer|min:0|max:100000'])->all();
        $rules['settings'] = 'required|array';
        $rules['settings.grace_days'] = 'sometimes|integer|min:0|max:60';
        $data = $request->validate($rules);
        foreach ($data['settings'] as $k => $v) {
            Setting::put($k, (int) $v);
        }
        \App\Models\AuditLog::record('settings.updated', null, $data['settings']);

        return back()->with('success', 'Settings saved.');
    }

    public function updatePlan(Request $request, Plan $plan)
    {
        $data = $request->validate([
            'name' => 'required|string|max:60',
            'tagline' => 'nullable|string|max:120',
            'price' => 'required|numeric|min:0|max:10000',
            'interval' => 'required|in:month,year',
            'max_children' => 'sometimes|integer|min:1|max:20',
            'trial_days' => 'required|integer|min:0|max:90',
            'features' => 'array',
            'features.*' => 'string|max:120',
            'is_active' => 'boolean',
        ]);
        $plan->update([...collect($data)->except('price')->all(), 'price_cents' => (int) round($data['price'] * 100)]);

        return back()->with('success', "{$plan->name} saved.");
    }

    public function goldPrice(Request $request)
    {
        $data = $request->validate(['rm_per_gram' => 'required|numeric|min:1|max:100000']);
        GoldPrice::updateOrCreate(['price_date' => today()], $data);

        return back()->with('success', 'Gold price updated for today.');
    }

    public function parents()
    {
        return Inertia::render('Admin/Parents', [
            'parents' => User::where('role', 'parent')->with(['subscription.plan', 'children.subscription.plan', 'children.centre', 'children.cohort'])->latest()->paginate(30)->through(fn ($u) => [
                'id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'phone' => $u->phone, 'joined' => $u->created_at->toDateString(),
                'plan' => $u->subscription?->plan->name, 'status' => $u->subscription?->effectiveStatus(),
                'children' => $u->children->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'age' => $c->age, 'avatar' => $c->avatar, 'centre' => $c->centre?->code, 'cohort' => $c->cohort?->name,
                    'plan' => ($c->subscription?->grantsAccess() ? $c->subscription : null)?->toUi() ?? $c->subscription?->toUi()]),
                'verified' => $u->hasVerifiedContact(),
            ]),
        ]);
    }
}
