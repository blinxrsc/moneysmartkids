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
