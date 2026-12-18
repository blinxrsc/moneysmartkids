<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\LicencePackage;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** FR-005 (licensee side): RM9,000 / RM15,000 packages, editable by HQ. */
class LicencePackageController extends Controller
{
    public function index()
    {
        return Inertia::render('Admin/LicencePackages', [
            'packages' => LicencePackage::withCount('centres')->orderBy('fee_cents')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $package = LicencePackage::create($this->data($request));
        AuditLog::record('licence_package.created', $package, ['name' => $package->name]);

        return back()->with('success', 'Package added.');
    }

    public function update(Request $request, LicencePackage $package)
    {
        $package->update($this->data($request));
        AuditLog::record('licence_package.updated', $package, $package->getChanges());

        return back()->with('success', "{$package->name} saved.");
    }

    private function data(Request $request): array
    {
        $d = $request->validate([
            'name' => 'required|string|max:80',
            'fee' => 'required|numeric|min:0|max:1000000',
            'duration_months' => 'required|integer|min:1|max:120',
            'max_students' => 'nullable|integer|min:1|max:100000',
            'description' => 'nullable|string|max:500',
            'features' => 'array',
            'features.*' => 'string|max:150',
            'is_active' => 'boolean',
        ]);

        return [...collect($d)->except('fee')->all(), 'fee_cents' => (int) round($d['fee'] * 100)];
    }
}
