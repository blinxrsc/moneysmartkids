import { useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { Pop } from '../../Components/ui';

/** Stands in for the payment gateway until a real one is connected. No real money moves. */
export default function SimulatedPayment({ payment, canSaveCard, testCards, cancelUrl }) {
    const [method, setMethod] = useState('card');
    const [card, setCard] = useState(testCards[0]?.last4 ?? '4242');
    const [save, setSave] = useState(true);
    const [busy, setBusy] = useState(false);
    const pay = () => router.post(route('payments.simulated.confirm', payment.id), { method, card, save_card: canSaveCard && method === 'card' && save },
        { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <div className="grid min-h-screen place-items-center bg-slate-100 p-5">
            <Head title="Test payment" />
            <Pop className="card w-full max-w-md">
                <div className="chip mb-3 bg-amber-100 text-amber-800">TEST MODE: no real money</div>
                <h1 className="text-3xl font-extrabold">Test payment</h1>
                <p className="mt-1 text-slate-600">{payment.description}</p>
                <div className="my-5 flex items-end justify-between">
                    <div className="font-display text-5xl font-extrabold">RM{(payment.amount_cents / 100).toFixed(2)}</div>
                    <div className="text-right text-xs text-slate-500">Reference<br /><span className="font-mono text-sm font-bold text-slate-700">{payment.reference}</span></div>
                </div>

                <div className="grid grid-cols-2 gap-2">
                    {[['card', '💳 Card'], ['fpx', '🏦 FPX online banking']].map(([k, l]) => (
                        <button key={k} type="button" onClick={() => setMethod(k)} className={`rounded-2xl border-4 py-3 font-bold ${method === k ? 'border-sky-400 bg-sky-50' : 'border-slate-100'}`}>{l}</button>
                    ))}
                </div>

                {method === 'card' ? (
                    <div className="mt-4 space-y-2">
                        {testCards.map((c) => (
                            <label key={c.last4} className={`flex cursor-pointer items-center gap-3 rounded-xl border-2 p-3 ${card === c.last4 ? 'border-sky-300 bg-sky-50' : 'border-slate-100'}`}>
                                <input type="radio" name="card" checked={card === c.last4} onChange={() => setCard(c.last4)} /> {c.label}
                            </label>
                        ))}
                        {canSaveCard && (
                            <label className="flex items-start gap-2 pt-2 text-sm text-slate-700">
                                <input type="checkbox" className="mt-0.5 h-5 w-5 accent-emerald-500" checked={save} onChange={(e) => setSave(e.target.checked)} />
                                Save this card and renew automatically at the end of each period. You can turn this off any time in Plan & billing.
                            </label>
                        )}
                    </div>
                ) : <p className="mt-4 text-sm text-slate-500">FPX is a one-off payment. You'll get a reminder before the plan ends.</p>}

                <button className="btn-primary mt-6 w-full" onClick={pay} disabled={busy}>Pay RM{(payment.amount_cents / 100).toFixed(2)}</button>
                <button className="btn-ghost mt-3 w-full" onClick={() => router.visit(cancelUrl)}>Cancel</button>
                <p className="mt-4 text-center text-xs text-slate-400">This page stands in for the payment gateway until a live one is connected.</p>
            </Pop>
        </div>
    );
}
