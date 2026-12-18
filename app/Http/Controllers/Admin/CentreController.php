<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\LicenceFee;
use App\Models\LicencePackage;
use App\Models\User;
use App\Services\LicenceFeeService;
use App\Services\StaffAccountService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** FR-001: HQ creates centres, sets licence period, status, owner, package and royalty split. */
class CentreController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->query('status');
        $centres = Centre::with(['owner', 'package'])->orderBy('code')->get()->map->summary();
        if ($status) {
            $centres = $centres->where('status', $status)->values();
        }

        return Inertia::render('Admin/Centres/Index', [
            'centres' => $centres,
            'status' => $status,
            'counts' => Centre::all()->countBy(fn ($c) => $c->effectiveStatus()),
            'expiring' => Centre::all()->filter->expiryWarning()->count(),
        ]);
    }

    public function create()
    {
        return Inertia::render('Admin/Centres/Form', $this->formData(null));
    }

    public function store(Request $request, StaffAccountService $staff, LicenceFeeService $fees)
    {
        $data = $this->validated($request, null);
        $temp = null;

        $centre = DB::transaction(function () use ($data, $staff, $fees, &$temp) {
            $ownerId = $data['owner_id'] ?? null;
            if (($data['owner_mode'] ?? 'existing') === 'new') {
                [$owner, $temp] = $staff->create(User::LICENSEE, $data['owner_name'], $data['owner_email'], $data['owner_phone'] ?? null);
                $ownerId = $owner->id;
            }
            $centre = Centre::create([
                ...$this->centreFields($data),
                'code' => Centre::nextCode(),
                'owner_id' => $ownerId,
                'status' => 'pending',
            ]);
            AuditLog::record('centre.created', $centre, ['code' => $centre->code, 'name' => $centre->name]);
            if (! empty($data['issue_fee']) && $centre->package) {
                $fees->issue($centre, $centre->package);
            }

            return $centre;
        });

        $redirect = redirect()->route('admin.centres.show', $centre)->with('success', "Centre {$centre->code} created.");

        return $temp ? $redirect->with('tempPassword', ['email' => $centre->owner->email, 'password' => $temp]) : $redirect;
    }

    public function show(Centre $centre)
    {
        $centre->load(['owner', 'package']);

        return Inertia::render('Admin/Centres/Show', [
            'centre' => [
                ...$centre->summary(),
                'company_name' => $centre->company_name,
                'ssm_number' => $centre->ssm_number,
                'email' => $centre->email,
                'phone' => $centre->phone,
                'address' => $centre->address,
                'bank_name' => $centre->bank_name,
                'bank_account_name' => $centre->bank_account_name,
                'bank_account_masked' => $this->mask($centre->bank_account_number),
                'notes' => $centre->notes,
                'stored_status' => $centre->status,
            ],
            'fees' => $centre->licenceFees()->latest()->get()->map->toUi(),
            'teachers' => $centre->teachers()->orderBy('name')->get(['id', 'name', 'email', 'phone', 'is_active']),
            'cohorts' => $centre->cohorts()->withCount('teachers')->orderByDesc('intake_month')->get(),
            'packages' => LicencePackage::where('is_active', true)->orderBy('fee_cents')->get(['id', 'name', 'fee_cents', 'duration_months']),
            'audit' => AuditLog::with('user:id,name')->where('subject_type', $centre->getMorphClass())->where('subject_id', $centre->id)
                ->latest('created_at')->limit(15)->get(['id', 'user_id', 'action', 'changes', 'created_at']),
        ]);
    }

    public function edit(Centre $centre)
    {
        return Inertia::render('Admin/Centres/Form', $this->formData($centre));
    }

    public function update(Request $request, Centre $centre)
    {
        $data = $this->validated($request, $centre);
        $fields = $this->centreFields($data);
        $fields['owner_id'] = $data['owner_id'] ?? null;
        if (empty($data['bank_account_number'])) {
            unset($fields['bank_account_number']);   // keep the stored number unless a new one is typed
        }
        $centre->fill($fields);
        $changes = collect($centre->getDirty())->except(['bank_account_number', 'updated_at'])->all();
        $centre->save();
        AuditLog::record('centre.updated', $centre, $changes);

        return redirect()->route('admin.centres.show', $centre)->with('success', 'Centre saved.');
    }

    public function updateStatus(Request $request, Centre $centre)
    {
        $data = $request->validate(['status' => ['required', Rule::in(Centre::STATUSES)], 'reason' => 'nullable|string|max:300']);
        $old = $centre->status;
        $centre->update(['status' => $data['status']]);
        AuditLog::record('centre.status_changed', $centre, ['from' => $old, 'to' => $data['status'], 'reason' => $data['reason'] ?? null]);

        return back()->with('success', 'Status changed to '.$data['status'].'.');
    }

    public function renew(Request $request, Centre $centre, LicenceFeeService $fees)
    {
        $data = $request->validate(['licence_package_id' => 'required|exists:licence_packages,id']);
        $package = LicencePackage::findOrFail($data['licence_package_id']);
        $start = $centre->licence_end && $centre->licence_end->isFuture() ? $centre->licence_end->copy()->addDay() : today();
        $fee = $fees->issue($centre, $package, "Licence renewal: {$package->name} package, from {$start->format('j M Y')}");
        $centre->update([
            'licence_package_id' => $package->id,
            'licence_end' => $start->copy()->addMonths($package->duration_months)->subDay(),
            'licence_start' => $centre->licence_start ?? $start,
        ]);
        AuditLog::record('centre.renewed', $centre, ['package' => $package->name, 'fee' => $fee->reference, 'licence_end' => $centre->licence_end->toDateString()]);

        return back()->with('success', "Licence extended to {$centre->licence_end->format('j M Y')}. Fee {$fee->reference} issued.");
    }

    public function issueFee(Request $request, Centre $centre, LicenceFeeService $fees)
    {
        $data = $request->validate(['licence_package_id' => 'required|exists:licence_packages,id', 'due_date' => 'required|date']);
        $fees->issue($centre, LicencePackage::findOrFail($data['licence_package_id']), null, $data['due_date']);

        return back()->with('success', 'Licence fee issued.');
    }

    public function markFeePaid(Request $request, LicenceFee $fee, LicenceFeeService $fees)
    {
        $data = $request->validate(['payment_reference' => 'required|string|max:120']);
        $fees->markPaid($fee, 'manual', $data['payment_reference']);

        return back()->with('success', "{$fee->reference} marked as paid.");
    }

    public function cancelFee(LicenceFee $fee, LicenceFeeService $fees)
    {
        $fees->cancel($fee);

        return back()->with('success', "{$fee->reference} cancelled.");
    }

    public function resetOwnerPassword(Centre $centre, StaffAccountService $staff)
    {
        abort_unless($centre->owner, 404);
        $temp = $staff->resetPassword($centre->owner);

        return back()->with('tempPassword', ['email' => $centre->owner->email, 'password' => $temp]);
    }

    // ------------------------------------------------------------------ helpers

    private function formData(?Centre $centre): array
    {
        return [
            'centre' => $centre ? [
                ...$centre->only(['id', 'code', 'name', 'company_name', 'ssm_number', 'email', 'phone', 'address', 'city', 'state', 'owner_id', 'licence_package_id', 'royalty_hq_percent', 'bank_name', 'bank_account_name', 'notes']),
                'licence_start' => $centre->licence_start?->toDateString(),
                'licence_end' => $centre->licence_end?->toDateString(),
                'bank_account_masked' => $this->mask($centre->bank_account_number),
            ] : null,
            'packages' => LicencePackage::where('is_active', true)->orderBy('fee_cents')->get(['id', 'name', 'fee_cents', 'duration_months']),
            'owners' => User::where('role', User::LICENSEE)->orderBy('name')->get(['id', 'name', 'email']),
            'states' => ['Johor', 'Kedah', 'Kelantan', 'Melaka', 'Negeri Sembilan', 'Pahang', 'Perak', 'Perlis', 'Pulau Pinang', 'Sabah', 'Sarawak', 'Selangor', 'Terengganu', 'W.P. Kuala Lumpur', 'W.P. Labuan', 'W.P. Putrajaya'],
        ];
    }

    private function validated(Request $request, ?Centre $centre): array
    {
        return $request->validate([
            'name' => 'required|string|max:120',
            'company_name' => 'nullable|string|max:150',
            'ssm_number' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:500',
            'city' => 'nullable|string|max:80',
            'state' => 'nullable|string|max:40',
            'licence_package_id' => 'nullable|exists:licence_packages,id',
            'licence_start' => 'nullable|date',
            'licence_end' => 'nullable|date|after_or_equal:licence_start',
            'royalty_hq_percent' => 'required|integer|min:0|max:100',
            'bank_name' => 'nullable|string|max:80',
            'bank_account_name' => 'nullable|string|max:120',
            'bank_account_number' => 'nullable|string|max:40',
            'notes' => 'nullable|string|max:2000',
            'owner_mode' => $centre ? 'nullable' : 'required|in:existing,new,none',
            'owner_id' => ['nullable', Rule::exists('users', 'id')->where('role', User::LICENSEE)],
            'owner_name' => 'required_if:owner_mode,new|nullable|string|max:120',
            'owner_email' => 'required_if:owner_mode,new|nullable|email|max:150|unique:users,email',
            'owner_phone' => 'nullable|string|max:30',
            'issue_fee' => 'boolean',
        ]);
    }

    private function centreFields(array $data): array
    {
        return collect($data)->only(['name', 'company_name', 'ssm_number', 'email', 'phone', 'address', 'city', 'state', 'licence_package_id', 'licence_start', 'licence_end', 'royalty_hq_percent', 'bank_name', 'bank_account_name', 'bank_account_number', 'notes'])->all();
    }

    private function mask(?string $number): ?string
    {
        return $number ? str_repeat('•', max(0, strlen($number) - 4)).substr($number, -4) : null;
    }
}
