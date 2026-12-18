import { router } from '@inertiajs/react';
import ParentLayout from '../../Layouts/ParentLayout';
import { PlanCards } from '../Pricing';
import { date, Pop } from '../../Components/ui';

export default function Billing({ plans, subscription, trialUsed, payments }) {
    const pick = (p) => router.post(route('parent.checkout'), { plan_id: p.id });
    return (
        <ParentLayout title="Plan & billing">
            <h1 className="text-4xl font-extrabold">Plan & billing ⭐</h1>
            {subscription && (
                <Pop className="card mt-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div className="label">Current plan</div>
                        <div className="font-display text-2xl font-extrabold">{subscription.plan} · <span className="text-brand-600">{subscription.status}</span></div>
                        <div className="text-slate-600">{subscription.status === 'trialing' ? 'Trial ends' : 'Until'} {date(subscription.ends_at)}</div>
                    </div>
                    {['active', 'trialing'].includes(subscription.status) && (
                        <button className="btn-ghost btn-sm" onClick={() => confirmCancel()}>Cancel plan</button>
                    )}
                </Pop>
            )}
            <h2 className="mb-4 mt-8 text-2xl font-extrabold">Pick a plan</h2>
            <PlanCards plans={plans} currentPlanId={subscription && subscription.status !== 'expired' ? subscription.plan_id : null} onPick={pick} trialUsed={trialUsed} />
            <p className="mt-4 text-sm text-slate-500">Payments are made by FPX online banking, card or e-wallet through our payment partner. Cancel anytime; access continues to the end of the paid period.</p>
            {payments.length > 0 && (
                <div className="card mt-8">
                    <h2 className="mb-3 text-xl font-extrabold">Payment history</h2>
                    <table className="w-full text-left">
                        <thead><tr className="text-sm text-slate-500"><th>Date</th><th>Amount</th><th>Reference</th></tr></thead>
                        <tbody>{payments.map((p) => <tr key={p.id} className="border-t"><td className="py-2">{date(p.paid_at)}</td><td>RM{(p.amount_cents / 100).toFixed(2)}</td><td className="font-mono text-sm">{p.gateway_reference}</td></tr>)}</tbody>
                    </table>
                </div>
            )}
        </ParentLayout>
    );

    function confirmCancel() {
        router.post(route('parent.cancel'));
    }
}
