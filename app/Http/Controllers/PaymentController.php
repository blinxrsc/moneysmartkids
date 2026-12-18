<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PaymentController extends Controller
{
    /** Fake FPX page used only when PAYMENT_GATEWAY=simulated. */
    public function simulated(Request $request, Payment $payment)
    {
        abort_unless($payment->user_id === $request->user()->id && config('services.payment_gateway') === 'simulated', 403);

        return Inertia::render('Parent/SimulatedPayment', [
            'payment' => ['id' => $payment->id, 'amount_cents' => $payment->amount_cents, 'description' => $payment->description, 'status' => $payment->status],
            'cancelUrl' => route($request->user()->homeRoute()),
        ]);
    }

    public function simulatedConfirm(Request $request, Payment $payment, PaymentService $payments)
    {
        abort_unless($payment->user_id === $request->user()->id && config('services.payment_gateway') === 'simulated', 403);
        $payments->complete($payment, 'SIM-'.strtoupper(bin2hex(random_bytes(4))));

        $user = $request->user();
        $message = $payment->payable_type ? 'Payment received. Thank you!' : "You're subscribed! 🎉";

        return redirect()->route($user->homeRoute())->with('success', $message)->with('celebrate', true);
    }

    /** Billplz server-to-server callback. Repeated callbacks for the same bill are ignored. */
    public function billplzCallback(Request $request, PaymentService $payments)
    {
        $data = $request->all();
        $signature = $data['x_signature'] ?? '';
        unset($data['x_signature']);
        ksort($data);
        $source = collect($data)->map(fn ($v, $k) => $k.$v)->implode('|');
        abort_unless(hash_equals(hash_hmac('sha256', $source, (string) config('services.billplz.x_signature')), $signature), 403);

        if (($data['paid'] ?? '') === 'true') {
            $payment = Payment::where('gateway', 'billplz')->where('gateway_reference', $data['id'] ?? '')->firstOrFail();
            $payments->complete($payment, $data['id']);
        }

        return response('OK');
    }
}
