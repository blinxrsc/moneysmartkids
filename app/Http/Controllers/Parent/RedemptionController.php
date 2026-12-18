<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\Redemption;
use App\Services\PointsService;
use Illuminate\Http\Request;

class RedemptionController extends Controller
{
    private function own(Request $request, Redemption $r): Redemption
    {
        abort_unless($r->child->parent_id === $request->user()->id, 404);

        return $r;
    }

    public function approve(Request $request, Redemption $redemption, PointsService $points)
    {
        $this->own($request, $redemption);
        $rules = match ($redemption->reward_type) {
            'cash' => ['payout_details' => 'required|string|max:300'],
            'gold' => ['payout_details' => 'required|string|max:300'],
            default => ['payout_details' => 'nullable|string|max:300'],
        };
        $data = $request->validate($rules, ['payout_details.required' => $redemption->reward_type === 'gold'
            ? 'Enter the gold account ID where the gold should go.'
            : 'Enter the bank account where the cash should go.']);
        $points->approveRedemption($redemption, $data['payout_details'] ?? null);

        return back()->with('success', 'Approved! The Money Smart Kids team will deliver the reward.');
    }

    public function decline(Request $request, Redemption $redemption, PointsService $points)
    {
        $this->own($request, $redemption);
        $points->declineRedemption($redemption, $request->input('note'));

        return back()->with('success', 'Declined. The points went back to the Vault.');
    }
}
