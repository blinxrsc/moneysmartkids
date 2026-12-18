<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Plan;
use App\Services\SubscriptionService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PaymentController extends Controller
{
    /** Fake FPX page used only when PAYMENT_GATEWAY=simulated. */
    public function simulated(Request $request, Payment $payment, Plan $plan)
    {
        abort_unless($payment->user_id === $request->user()->id && config('services.payment_gateway') === 'simulated', 403);

        return Inertia::render('Parent/SimulatedPayment', ['payment' => $payment, 'plan' => $plan]);
    }

    public function simulatedConfirm(Request $request, Payment $payment, Plan $plan, SubscriptionService $subs)
    {
        abort_unless($payment->user_id === $request->user()->id && config('services.payment_gateway') === 'simulated', 403);
        $subs->markPaid($payment, $plan, 'SIM-'.strtoupper(bin2hex(random_bytes(4))));

        return redirect()->route('parent.dashboard')->with('success', "You're subscribed to {$plan->name}! 🎉")->with('celebrate', true);
    }

    /** Billplz server-to-server callback. */
    public function billplzCallback(Request $request, SubscriptionService $subs)
    {
        $data = $request->all();
        $signature = $data['x_signature'] ?? '';
        unset($data['x_signature']);
        ksort($data);
        $source = collect($data)->map(fn ($v, $k) => $k.$v)->implode('|');
        abort_unless(hash_equals(hash_hmac('sha256', $source, (string) config('services.billplz.x_signature')), $signature), 403);

        if (($data['paid'] ?? '') === 'true') {
            $payment = Payment::where('gateway', 'billplz')->where('gateway_reference', $data['id'] ?? '')->firstOrFail();
            $plan = Plan::findOrFail($payment->plan_id);
            $subs->markPaid($payment, $plan, $data['id']);
        }

        return response('OK');
    }
}
