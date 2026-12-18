<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\LicenceFee;
use App\Models\LicencePackage;
use App\Models\Payment;
use App\Models\User;
use App\Services\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class LicenceFeeService
{
    public function __construct(private PaymentGateway $gateway) {}

    /** Issues the licence fee for a centre's package (FR-001: licensee fee and package). */
    public function issue(Centre $centre, LicencePackage $package, ?string $description = null, ?string $dueDate = null): LicenceFee
    {
        $fee = $centre->licenceFees()->create([
            'licence_package_id' => $package->id,
            'reference' => LicenceFee::nextReference(),
            'description' => $description ?? "Licence fee: {$package->name} package ({$package->duration_months} months)",
            'amount_cents' => $package->fee_cents,
            'due_date' => $dueDate ?? now()->addDays(14)->toDateString(),
        ]);
        AuditLog::record('licence_fee.issued', $fee, ['centre' => $centre->code, 'amount' => $fee->amount_cents / 100]);

        return $fee;
    }

    /** Starts an online payment for an unpaid fee and returns the gateway URL. */
    public function checkout(LicenceFee $fee, User $payer): string
    {
        if ($fee->status !== 'unpaid') {
            throw ValidationException::withMessages(['fee' => 'This fee is not waiting for payment.']);
        }
        $payment = Payment::create([
            'user_id' => $payer->id,
            'payable_type' => $fee->getMorphClass(),
            'payable_id' => $fee->id,
            'description' => "{$fee->reference} · {$fee->description}",
            'amount_cents' => $fee->amount_cents,
            'gateway' => $this->gateway->name(),
            'status' => 'pending',
        ]);

        return $this->gateway->startPayment($payment, $payer);
    }

    /**
     * Marks a fee paid (online or a bank transfer recorded by HQ). A pending centre
     * becomes active and gets its licence period, starting today if none was set.
     */
    public function markPaid(LicenceFee $fee, string $via, string $reference): void
    {
        DB::transaction(function () use ($fee, $via, $reference) {
            $fee = LicenceFee::whereKey($fee->id)->lockForUpdate()->firstOrFail();
            if ($fee->status !== 'unpaid') {
                throw ValidationException::withMessages(['fee' => 'This fee is already settled.']);
            }
            $fee->update(['status' => 'paid', 'paid_at' => now(), 'paid_via' => $via, 'payment_reference' => $reference]);

            $centre = $fee->centre;
            if ($centre->status === 'pending') {
                $start = $centre->licence_start ?? today();
                $months = $fee->package?->duration_months ?? $centre->package?->duration_months ?? 12;
                $centre->update([
                    'status' => 'active',
                    'licence_start' => $start,
                    'licence_end' => $centre->licence_end ?? $start->copy()->addMonths($months)->subDay(),
                ]);
            }
            AuditLog::record('licence_fee.paid', $fee, ['via' => $via, 'reference' => $reference]);
        });
    }

    public function cancel(LicenceFee $fee): void
    {
        if ($fee->status !== 'unpaid') {
            throw ValidationException::withMessages(['fee' => 'Only unpaid fees can be cancelled.']);
        }
        $fee->update(['status' => 'cancelled']);
        AuditLog::record('licence_fee.cancelled', $fee);
    }
}
