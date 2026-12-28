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
            'payment' => ['id' => $payment->id, 'reference' => $payment->reference, 'amount_cents' => $payment->amount_cents, 'description' => $payment->description, 'status' => $payment->status],
            'canSaveCard' => ! $payment->isLicenceFee(),
            'testCards' => collect(\App\Services\Payments\SimulatedGateway::TEST_CARDS)->map(fn ($c, $k) => ['last4' => (string) $k, 'label' => $c['label']])->values(),
            'cancelUrl' => $payment->isLicenceFee() ? route($request->user()->homeRoute()) : route('parent.billing'),
        ]);
    }

    public function simulatedConfirm(Request $request, Payment $payment, PaymentService $payments)
    {
        abort_unless($payment->user_id === $request->user()->id && config('services.payment_gateway') === 'simulated', 403);
        $data = $request->validate(['method' => 'required|in:fpx,card', 'card' => 'nullable|in:4242,0002', 'save_card' => 'boolean']);
        $card = $data['method'] === 'card' && ($data['save_card'] ?? false) && ! $payment->isLicenceFee()
            ? \App\Services\Payments\SimulatedGateway::cardFor($data['card'] ?? '4242') : null;
        $payments->complete($payment, 'SIM-'.strtoupper(bin2hex(random_bytes(4))), $data['method'], $card);

        if ($payment->isLicenceFee()) {
            return redirect()->route($request->user()->homeRoute())->with('success', 'Payment received. Thank you!')->with('celebrate', true);
        }

        return redirect()->route('parent.billing')->with('success', "Payment received ({$payment->reference}). Learning is open! 🎉")->with('celebrate', true);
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
            $payments->complete($payment, $data['id'], 'fpx');
        } elseif (($data['state'] ?? '') === 'deleted') {
            $payment = Payment::where('gateway', 'billplz')->where('gateway_reference', $data['id'] ?? '')->first();
            $payment && $payments->fail($payment, 'Bill cancelled');
        }

        return response('OK');
    }
}
