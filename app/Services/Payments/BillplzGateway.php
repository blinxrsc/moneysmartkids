<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Billplz (FPX, cards, e-wallets in Malaysia). Set BILLPLZ_API_KEY, BILLPLZ_COLLECTION_ID
 * and BILLPLZ_X_SIGNATURE in .env, and PAYMENT_GATEWAY=billplz.
 * The callback route (payments.billplz.callback) must verify the X-Signature before marking paid.
 */
class BillplzGateway implements PaymentGateway
{
    public function name(): string
    {
        return 'billplz';
    }

    public function startPayment(Payment $payment, User $user): string
    {
        $key = config('services.billplz.key');
        if (! $key) {
            throw new RuntimeException('Billplz is not configured.');
        }
        $base = config('services.billplz.sandbox') ? 'https://www.billplz-sandbox.com' : 'https://www.billplz.com';
        $response = Http::withBasicAuth($key, '')->asForm()->post("$base/api/v3/bills", [
            'collection_id' => config('services.billplz.collection_id'),
            'email' => $user->email,
            'name' => $user->name,
            'amount' => $payment->amount_cents,
            'description' => 'Money Smart Kids - '.($payment->description ?? 'Payment'),
            'callback_url' => route('payments.billplz.callback'),
            'redirect_url' => $payment->isLicenceFee() ? route('centre.dashboard') : route('parent.billing'),
            'reference_1_label' => 'Payment',
            'reference_1' => (string) $payment->id,
        ])->throw()->json();
        $payment->update(['gateway_reference' => $response['id']]);

        return $response['url'];
    }
}
