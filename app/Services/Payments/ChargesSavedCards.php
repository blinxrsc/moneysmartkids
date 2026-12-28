<?php

namespace App\Services\Payments;

use App\Models\Payment;
use App\Models\PaymentMethod;

/**
 * A gateway that can save a card at the first payment and charge it again later
 * (URS FR-006: subscription renewal by credit/debit card). The real gateway chosen
 * for go-live must support card tokenisation for auto-renewal to work.
 */
interface ChargesSavedCards
{
    public function chargeSavedCard(Payment $payment, PaymentMethod $method): ChargeResult;
}
