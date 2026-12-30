<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Support\Facades\URL;

/**
 * For development and demos only: sends the parent to a test payment page that
 * confirms instantly. Two test cards are offered: "4242" renews fine, "0002" is
 * declined at renewal, to try the grace-period flow. Replace before going live.
 */
class SimulatedGateway implements ChargesSavedCards, PaymentGateway
{
    public const TEST_CARDS = [
        '4242' => ['brand' => 'Visa', 'label' => 'Test Visa •••• 4242 (renews OK)'],
        '0002' => ['brand' => 'Mastercard', 'label' => 'Test Mastercard •••• 0002 (declined at renewal)'],
    ];

    public function name(): string
    {
        return 'simulated';
    }

    public function startPayment(Payment $payment, User $user): string
    {
        return URL::temporarySignedRoute('payments.simulated', now()->addMinutes(30), ['payment' => $payment->id]);
    }

    /** The card details the test page "returns", as a real gateway would after tokenising a card. */
    public static function cardFor(string $last4): array
    {
        $card = self::TEST_CARDS[$last4] ?? self::TEST_CARDS['4242'];

        return ['token' => 'sim_tok_'.$last4.'_'.bin2hex(random_bytes(4)), 'brand' => $card['brand'], 'last4' => $last4, 'exp_month' => 12, 'exp_year' => (int) now()->addYears(3)->format('Y')];
    }

    public function chargeSavedCard(Payment $payment, PaymentMethod $method): ChargeResult
    {
        if (str_starts_with($method->token, 'sim_tok_0002')) {
            return ChargeResult::failed('Card declined by the bank (test card 0002).');
        }

        return ChargeResult::paid('SIM-R-'.strtoupper(bin2hex(random_bytes(4))));
    }
}
