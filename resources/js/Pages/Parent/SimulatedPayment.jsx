import { Head, router } from '@inertiajs/react';
import { Pop } from '../../Components/ui';

export default function SimulatedPayment({ payment, plan }) {
    return (
        <div className="grid min-h-screen place-items-center bg-slate-100 p-5">
            <Head title="Test payment" />
            <Pop className="card w-full max-w-md text-center">
                <div className="chip mb-3 bg-amber-100 text-amber-800">TEST MODE — no real money</div>
                <h1 className="text-3xl font-extrabold">Simulated FPX payment</h1>
                <p className="mt-2 text-slate-600">{plan.name} plan</p>
                <div className="my-6 font-display text-5xl font-extrabold">RM{(payment.amount_cents / 100).toFixed(2)}</div>
                <p className="mb-6 text-sm text-slate-500">This page stands in for the payment gateway until Billplz (or another FPX provider) is connected.</p>
                <button className="btn-primary w-full" onClick={() => router.post(route('payments.simulated.confirm', [payment.id, plan.id]))}>Pay now</button>
                <button className="btn-ghost mt-3 w-full" onClick={() => router.visit(route('parent.billing'))}>Cancel</button>
            </Pop>
        </div>
    );
}
