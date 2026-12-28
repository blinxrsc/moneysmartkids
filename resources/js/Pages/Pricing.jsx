import { Link, usePage } from '@inertiajs/react';
import PublicLayout from '../Layouts/PublicLayout';
import { Pop } from '../Components/ui';

export function PlanCards({ plans, currentPlanId, onPick, trialUsed }) {
    return (
        <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
            {plans.map((p, i) => {
                const free = p.price_cents === 0;
                const current = currentPlanId === p.id;
                const popular = p.slug === 'annual';
                return (
                    <Pop key={p.id} delay={i * 0.08} className={`card relative flex flex-col ${popular ? 'ring-4 ring-amber-300' : ''}`}>
                        {popular && <span className="chip absolute -top-3 left-1/2 -translate-x-1/2 bg-amber-400 text-amber-900">⭐ Best value</span>}
                        <div className="font-display text-2xl font-extrabold">{p.name}</div>
                        <div className="text-sm font-semibold text-slate-500">{p.tagline}</div>
                        <div className="my-4 font-display text-4xl font-extrabold text-brand-600">
                            {free ? 'FREE' : 'RM' + (p.price_cents / 100).toFixed(2)}
                            <span className="text-base font-bold text-slate-400">{free ? ` · ${p.trial_days} days` : ` / child / ${p.interval}`}</span>
                        </div>
                        <ul className="mb-6 flex-1 space-y-2">
                            {(p.features || []).map((f) => <li key={f} className="flex gap-2 font-semibold text-slate-700"><span>✅</span>{f}</li>)}
                        </ul>
                        {onPick ? (
                            <button disabled={current || (free && trialUsed)} onClick={() => onPick(p)} className={free ? 'btn-ghost' : 'btn-primary'}>
                                {current ? 'Current plan' : free ? (trialUsed ? 'Trial used' : 'Start free trial') : 'Choose ' + p.name}
                            </button>
                        ) : (
                            <Link href={route('register')} className={free ? 'btn-ghost' : 'btn-primary'}>{free ? 'Start free trial' : 'Get started'}</Link>
                        )}
                    </Pop>
                );
            })}
        </div>
    );
}

export default function Pricing({ plans }) {
    return (
        <PublicLayout title="Pricing">
            <div className="py-8 text-center">
                <h1 className="text-5xl font-extrabold">Choose your plan</h1>
                <p className="mt-3 text-lg text-slate-600">One plan per child. Pay monthly or yearly by FPX or card. Cancel any time.</p>
            </div>
            <PlanCards plans={plans} />
            <div className="card mt-10 text-center">
                <div className="font-display text-2xl font-extrabold">🏫 Schools & enrichment centres</div>
                <p className="mt-1 text-slate-600">Classroom pricing and group discounts are available. Contact the Money Smart Kids team.</p>
            </div>
        </PublicLayout>
    );
}
