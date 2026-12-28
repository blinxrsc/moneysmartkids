<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Centre;
use App\Models\Payment;
use App\Services\PaymentService;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** HQ payment report by period (URS FR-006, first part of FR-007), with CSV export and manual recording. */
class PaymentReportController extends Controller
{
    private const TZ = 'Asia/Kuala_Lumpur';

    public function index(Request $request)
    {
        $f = $this->filters($request);
        $rows = $this->query($f)->with(['user:id,name,email', 'items.child:id,name', 'items.centre:id,code', 'payable'])->latest()->paginate(50)->withQueryString();

        $paid = $this->query([...$f, 'status' => 'paid'])->get(['id', 'amount_cents', 'payable_type', 'is_renewal']);
        $byCentre = \App\Models\PaymentItem::query()
            ->whereIn('payment_id', $this->query([...$f, 'status' => 'paid', 'type' => 'subscription'])->select('id'))
            ->selectRaw('centre_id, COUNT(DISTINCT child_id) as students, SUM(amount_cents) as amount_cents')
            ->groupBy('centre_id')->get();
        $centres = Centre::orderBy('code')->get(['id', 'code', 'name']);

        return Inertia::render('Admin/Payments', [
            'payments' => $rows->through(fn (Payment $p) => [
                ...$p->toUi(),
                'payer' => $p->user ? ['name' => $p->user->name, 'email' => $p->user->email] : null,
                'type' => $p->isLicenceFee() ? 'licence' : 'subscription',
                'children' => $p->items->map(fn ($i) => $i->child?->name)->filter()->values(),
                'centres' => $p->isLicenceFee() ? [$p->payable?->centre?->code] : $p->items->map(fn ($i) => $i->centre?->code)->filter()->unique()->values(),
            ]),
            'totals' => [
                'paid_cents' => (int) $paid->sum('amount_cents'),
                'paid_count' => $paid->count(),
                'subscription_cents' => (int) $paid->whereNull('payable_type')->sum('amount_cents'),
                'licence_cents' => (int) $paid->whereNotNull('payable_type')->sum('amount_cents'),
                'renewal_cents' => (int) $paid->where('is_renewal', true)->sum('amount_cents'),
                'failed_count' => $this->query([...$f, 'status' => 'failed'])->count(),
                'pending_count' => $this->query([...$f, 'status' => 'pending'])->count(),
            ],
            'byCentre' => $byCentre->map(fn ($r) => [
                'centre' => $centres->firstWhere('id', $r->centre_id)?->only(['code', 'name']) ?? ['code' => '—', 'name' => 'No centre'],
                'students' => (int) $r->students, 'amount_cents' => (int) $r->amount_cents,
            ])->sortByDesc('amount_cents')->values(),
            'centres' => $centres,
            'filters' => $f,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $f = $this->filters($request);
        $name = "msk-payments-{$f['from']}-to-{$f['to']}.csv";

        return response()->streamDownload(function () use ($f) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Reference', 'Created', 'Paid', 'Status', 'Type', 'Renewal', 'Method', 'Payer', 'Email', 'Children', 'Centre', 'Description', 'Amount (RM)', 'Gateway reference', 'Failure reason']);
            $this->query($f)->with(['user:id,name,email', 'items.child:id,name', 'items.centre:id,code', 'payable'])->orderBy('id')
                ->chunk(500, function ($chunk) use ($out) {
                    foreach ($chunk as $p) {
                        $centre = $p->isLicenceFee() ? $p->payable?->centre?->code : $p->items->map(fn ($i) => $i->centre?->code)->filter()->unique()->implode(' ');
                        fputcsv($out, array_map([$this, 'cell'], [
                            $p->reference, $p->created_at?->timezone(self::TZ)->format('Y-m-d H:i'), $p->paid_at?->timezone(self::TZ)->format('Y-m-d H:i'),
                            $p->status, $p->isLicenceFee() ? 'Licence fee' : 'Subscription', $p->is_renewal ? 'yes' : 'no', $p->method,
                            $p->user?->name, $p->user?->email, $p->items->map(fn ($i) => $i->child?->name)->filter()->implode(', '), $centre,
                            $p->description, number_format($p->amount_cents / 100, 2, '.', ''), $p->gateway_reference, $p->failure_reason,
                        ]));
                    }
                });
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Record a subscription payment received outside the gateway (bank transfer, cash at the centre). */
    public function markPaid(Request $request, Payment $payment, PaymentService $payments)
    {
        abort_if($payment->isLicenceFee(), 422, 'Record licence fees from the centre page.');
        abort_unless(in_array($payment->status, ['pending', 'failed']), 422, 'This payment is already settled.');
        $data = $request->validate(['reference' => 'required|string|max:120', 'note' => 'nullable|string|max:250']);
        if ($payment->status === 'failed') {
            $payment->update(['status' => 'pending']);
        }
        $payments->complete($payment, $data['reference'], 'manual', null, $request->user(), $data['note'] ?? null);

        return back()->with('success', "{$payment->reference} recorded as paid.");
    }

    /** Stops a spreadsheet from treating a cell as a formula. */
    private function cell($v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => 'nullable|date', 'to' => 'nullable|date', 'status' => 'nullable|in:paid,pending,failed',
            'type' => 'nullable|in:subscription,licence', 'centre' => 'nullable|integer', 'q' => 'nullable|string|max:100',
        ]);
        $now = now(self::TZ);

        return [
            'from' => $data['from'] ?? $now->copy()->startOfMonth()->toDateString(),
            'to' => $data['to'] ?? $now->toDateString(),
            'status' => $data['status'] ?? null, 'type' => $data['type'] ?? null,
            'centre' => isset($data['centre']) ? (int) $data['centre'] : null, 'q' => trim((string) ($data['q'] ?? '')),
        ];
    }

    /** Paid payments are dated by when they were paid; others by when they were created. */
    private function query(array $f)
    {
        $from = Carbon::parse($f['from'], self::TZ)->startOfDay()->utc();
        $to = Carbon::parse($f['to'], self::TZ)->endOfDay()->utc();
        $licence = (new \App\Models\LicenceFee)->getMorphClass();

        return Payment::query()
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('status', 'paid')->whereBetween('paid_at', [$from, $to]))
                ->orWhere(fn ($w) => $w->where('status', '!=', 'paid')->whereBetween('created_at', [$from, $to])))
            ->when($f['status'], fn ($q, $s) => $q->where('status', $s))
            ->when($f['type'] === 'subscription', fn ($q) => $q->whereNull('payable_type'))
            ->when($f['type'] === 'licence', fn ($q) => $q->where('payable_type', $licence))
            ->when($f['centre'], fn ($q, $c) => $q->where(fn ($w) => $w->whereHas('items', fn ($i) => $i->where('centre_id', $c))
                ->orWhere(fn ($l) => $l->where('payable_type', $licence)->whereIn('payable_id', \App\Models\LicenceFee::where('centre_id', $c)->select('id')))))
            ->when($f['q'] !== '', function ($q) use ($f) {
                $like = '%'.mb_strtolower($f['q']).'%';
                $q->where(fn ($w) => $w->whereRaw('LOWER(reference) LIKE ?', [$like])->orWhereRaw('LOWER(gateway_reference) LIKE ?', [$like])
                    ->orWhereHas('user', fn ($u) => $u->whereRaw('LOWER(email) LIKE ?', [$like])->orWhereRaw('LOWER(name) LIKE ?', [$like])));
            });
    }
}
