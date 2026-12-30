import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import ParentLayout from '../../Layouts/ParentLayout';
import { date, Empty, Pop } from '../../Components/ui';
import { PlanChip } from './Dashboard';

const rm = (cents) => 'RM' + (cents / 100).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const STATUS_TONE = { paid: 'bg-emerald-100 text-emerald-700', failed: 'bg-rose-100 text-rose-700', pending: 'bg-slate-100 text-slate-600' };

function PlanPicker({ plans, value, onChange, trialUsed }) {
    return (
        <div className="flex flex-wrap gap-2">
            {plans.filter((p) => p.price_cents > 0 || !trialUsed).map((p) => (
                <button type="button" key={p.id} onClick={() => onChange(p.id)}
                    className={`rounded-2xl border-4 px-3 py-2 text-left transition ${value === p.id ? 'border-emerald-400 bg-emerald-50' : 'border-slate-100 bg-white hover:border-slate-200'}`}>
                    <div className="font-display font-extrabold">{p.name}</div>
                    <div className="text-sm font-bold text-slate-600">{p.price_cents === 0 ? `Free · ${p.trial_days} days` : `${rm(p.price_cents)} / ${p.interval}`}</div>
                </button>
            ))}
        </div>
    );
}

function ChildPlan({ child, plans, cards, selected, planId, onToggle, onPlan }) {
    const sub = child.subscription;
    const [cardId, setCardId] = useState(cards.find((c) => !c.expired)?.id ?? '');
    const live = sub && ['active', 'cancelled', 'grace'].includes(sub.status);
    const payLabel = !sub || ['expired', 'trialing'].includes(sub.status) ? 'Pay for this child' : sub.status === 'grace' ? 'Pay now to keep learning' : 'Pay ahead (adds time after the current period)';

    return (
        <Pop className={`card ${selected ? 'ring-4 ring-emerald-300' : ''}`}>
            <div className="flex items-start gap-3">
                <span className="grid h-14 w-14 shrink-0 place-items-center rounded-2xl bg-gradient-to-br from-amber-100 to-pink-100 text-3xl">{child.avatar}</span>
                <div className="min-w-0 flex-1">
                    <div className="font-display text-xl font-extrabold">{child.name}</div>
                    <div className="text-sm text-slate-500">🏫 {child.centre ?? 'No centre yet'}</div>
                    <div className="mt-2"><PlanChip sub={sub ?? child.family_plan} /></div>
                </div>
            </div>

            {sub?.status === 'grace' && (
                <p className="mt-3 rounded-xl bg-rose-50 p-3 text-sm font-semibold text-rose-700">The last payment didn't go through. {child.name} can keep learning until {date(sub.grace_ends_at)}. Pay now to avoid a break.</p>
            )}

            {live && (
                <div className="mt-3 rounded-xl bg-slate-50 p-3 text-sm">
                    {sub.auto_renew && sub.payment_method ? (
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            {sub.retries_left !== null ? (
                                <span>{sub.retries_left > 0 ? <>🔁 We'll try {sub.payment_method.label} again tomorrow ({sub.retries_left} {sub.retries_left === 1 ? 'try' : 'tries'} left), or pay now below.</> : <>⚠️ {sub.payment_method.label} was declined 3 times, so we've stopped trying. Please pay below.</>}</span>
                            ) : <span>🔁 Renews automatically on <b>{date(sub.renews_at ?? sub.ends_at)}</b> with {sub.payment_method.label}</span>}
                            <button className="font-bold text-rose-600" onClick={() => router.post(route('parent.subscriptions.cancel', sub.id), {}, { preserveScroll: true })}>Turn off</button>
                        </div>
                    ) : (
                        <div className="flex flex-wrap items-center justify-between gap-2">
                            <span>{sub.status === 'cancelled' ? '⏹️ Will not renew. Learning continues until ' : '✋ Pay by hand before '}<b>{date(sub.ends_at)}</b></span>
                            {cards.length > 0 ? (
                                <span className="flex items-center gap-2">
                                    <select className="input w-auto py-1 text-sm" value={cardId} onChange={(e) => setCardId(e.target.value)} aria-label="Card for auto-renewal">
                                        {cards.map((c) => <option key={c.id} value={c.id} disabled={c.expired}>{c.label}{c.expired ? ' (expired)' : ''}</option>)}
                                    </select>
                                    <button className="font-bold text-emerald-700" onClick={() => router.post(route('parent.subscriptions.resume', sub.id), { payment_method_id: cardId || null }, { preserveScroll: true })}>Turn on auto-renew</button>
                                </span>
                            ) : sub.status === 'cancelled' && (
                                <button className="font-bold text-emerald-700" onClick={() => router.post(route('parent.subscriptions.resume', sub.id), {}, { preserveScroll: true })}>Keep plan</button>
                            )}
                        </div>
                    )}
                </div>
            )}

            <label className="mt-4 flex items-center gap-2 font-bold">
                <input type="checkbox" className="h-5 w-5 accent-emerald-500" checked={selected} onChange={(e) => onToggle(e.target.checked)} />
                {payLabel}
            </label>
            {selected && <div className="mt-3"><PlanPicker plans={plans} value={planId} onChange={onPlan} trialUsed={child.trial_used} /></div>}
        </Pop>
    );
}

export default function Billing({ plans, children, cards, payments, graceDays }) {
    const defaultPlan = (plans.find((p) => p.price_cents > 0 && p.interval === 'month') ?? plans[0])?.id;
    const needsPlan = (c) => (!c.subscription && !c.family_plan) || ['expired', 'grace'].includes(c.subscription?.status);
    const [picks, setPicks] = useState(() => Object.fromEntries(children.filter(needsPlan).map((c) => [c.id, c.subscription?.plan_id && plans.some((p) => p.id === c.subscription.plan_id) ? c.subscription.plan_id : defaultPlan])));
    const [busy, setBusy] = useState(false);

    const total = useMemo(() => Object.values(picks).reduce((s, id) => s + (plans.find((p) => p.id === id)?.price_cents ?? 0), 0), [picks, plans]);
    const count = Object.keys(picks).length;

    const toggle = (child, on) => setPicks((p) => {
        const next = { ...p };
        if (on) next[child.id] = defaultPlan; else delete next[child.id];
        return next;
    });
    const pay = () => router.post(route('parent.checkout'), { items: Object.entries(picks).map(([child_id, plan_id]) => ({ child_id: Number(child_id), plan_id })) },
        { onStart: () => setBusy(true), onFinish: () => setBusy(false), preserveScroll: true });

    return (
        <ParentLayout title="Plan & billing">
            <h1 className="text-4xl font-extrabold">Plan & billing ⭐</h1>
            <p className="mt-1 text-slate-600">Each child has their own plan. Pick the children to pay for, choose monthly or yearly, and pay once for all of them.</p>

            {children.length === 0 ? <div className="mt-6"><Empty emoji="🐣">Add a child on Family HQ first, then choose their plan here.</Empty></div> : (
                <div className="mt-6 grid gap-4 lg:grid-cols-2">
                    {children.map((c) => (
                        <ChildPlan key={c.id} child={c} plans={plans} cards={cards} selected={c.id in picks} planId={picks[c.id]}
                            onToggle={(on) => toggle(c, on)} onPlan={(id) => setPicks((p) => ({ ...p, [c.id]: id }))} />
                    ))}
                </div>
            )}

            {count > 0 && (
                <div className="sticky bottom-4 z-10 mt-6">
                    <Pop className="card flex flex-wrap items-center justify-between gap-3 border-4 border-emerald-200">
                        <div>
                            <div className="label">To pay now</div>
                            <div className="font-display text-3xl font-extrabold">{rm(total)}</div>
                            <div className="text-sm text-slate-500">{count} {count === 1 ? 'child' : 'children'} · FPX online banking or card. Save your card at payment to renew automatically.</div>
                        </div>
                        <button className="btn-primary" onClick={pay} disabled={busy}>{total === 0 ? 'Start free trial' : 'Continue to payment →'}</button>
                    </Pop>
                </div>
            )}

            <p className="mt-4 text-sm text-slate-500">Paying before a plan ends adds the new period after it, so no days are lost. If a payment is missed, your child keeps learning for {graceDays} days while you sort it out.</p>

            <div className="mt-8 grid gap-6 lg:grid-cols-3">
                <section className="card">
                    <h2 className="mb-3 text-xl font-extrabold">💳 Saved cards</h2>
                    {cards.length === 0 ? <p className="text-sm text-slate-500">No saved cards. Choose "save card" when you pay by card to turn on auto-renewal.</p> : (
                        <ul className="space-y-2">{cards.map((c) => (
                            <li key={c.id} className="flex items-center justify-between rounded-xl bg-slate-50 p-3">
                                <span><b>{c.label}</b><span className={`ml-2 text-sm ${c.expired ? 'font-bold text-rose-600' : 'text-slate-500'}`}>{c.expired ? 'expired' : `exp ${c.expires}`}</span></span>
                                <button className="text-sm font-bold text-rose-600" onClick={() => router.delete(route('parent.cards.destroy', c.id), { preserveScroll: true })}>Remove</button>
                            </li>
                        ))}</ul>
                    )}
                </section>
                <section className="card overflow-x-auto lg:col-span-2">
                    <h2 className="mb-3 text-xl font-extrabold">🧾 Payment history</h2>
                    {payments.length === 0 ? <p className="text-sm text-slate-500">No payments yet.</p> : (
                        <table className="w-full text-left text-sm">
                            <thead className="text-slate-500"><tr><th className="py-1">Date</th><th>Reference</th><th>For</th><th>Amount</th><th>Status</th></tr></thead>
                            <tbody>{payments.map((p) => (
                                <tr key={p.id} className="border-t">
                                    <td className="py-2">{date(p.paid_at ?? p.created_at)}</td>
                                    <td className="font-mono">{p.reference}</td>
                                    <td>{p.description}<div className="text-xs text-slate-500">{p.method_label}{p.is_renewal ? ' · auto-renewal' : ''}{p.failure_reason ? ` · ${p.failure_reason}` : ''}</div></td>
                                    <td className="font-bold">{rm(p.amount_cents)}</td>
                                    <td><span className={`chip ${STATUS_TONE[p.status]}`}>{p.status}</span></td>
                                </tr>
                            ))}</tbody>
                        </table>
                    )}
                </section>
            </div>
        </ParentLayout>
    );
}
