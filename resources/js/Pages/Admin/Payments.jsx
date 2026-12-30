import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { day, FilterSelect, money } from '../../Components/staff';
import { Empty, Modal } from '../../Components/ui';

const TONE = { paid: 'bg-emerald-100 text-emerald-700', pending: 'bg-slate-100 text-slate-600', failed: 'bg-rose-100 text-rose-700' };
const cents = (c) => money(c / 100);

function Tile({ label, value, sub }) {
    return (
        <div className="card py-4">
            <div className="label">{label}</div>
            <div className="font-display text-2xl font-extrabold">{value}</div>
            {sub && <div className="text-sm text-slate-500">{sub}</div>}
        </div>
    );
}

function RecordPayment({ payment, onClose }) {
    const form = useForm({ reference: '', note: '' });
    return (
        <Modal open={!!payment} onClose={onClose} title="Record payment received">
            {payment && (
                <form onSubmit={(e) => { e.preventDefault(); form.post(route('admin.payments.mark-paid', payment.id), { preserveScroll: true, onSuccess: onClose }); }} className="space-y-3">
                    <p className="text-slate-600">{payment.reference} · {payment.description} · <b>{cents(payment.amount_cents)}</b></p>
                    <p className="text-sm text-slate-500">Use this for money received outside the gateway, such as a bank transfer or cash at the centre. The child's plan starts as if paid online.</p>
                    <div><label className="label">Bank or receipt reference</label><input className="input" value={form.data.reference} onChange={(e) => form.setData('reference', e.target.value)} />
                        {form.errors.reference && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors.reference}</p>}</div>
                    <div><label className="label">Note (optional)</label><input className="input" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></div>
                    <button className="btn-primary w-full" disabled={form.processing}>Mark as paid</button>
                </form>
            )}
        </Modal>
    );
}

export default function Payments({ payments, totals, byCentre, centres, filters }) {
    const [q, setQ] = useState(filters.q ?? '');
    const [recording, setRecording] = useState(null);
    const apply = (patch) => router.get(route('admin.payments'), { ...filters, q, ...patch }, { preserveState: true, preserveScroll: true, replace: true });
    const exportUrl = route('admin.payments.export', Object.fromEntries(Object.entries({ ...filters, q }).filter(([, v]) => v !== null && v !== '')));

    return (
        <StaffLayout title="Payments">
            <div className="card flex flex-wrap items-end gap-3 py-4">
                <div><label className="label">From</label><input type="date" className="input py-2" value={filters.from} onChange={(e) => apply({ from: e.target.value })} /></div>
                <div><label className="label">To</label><input type="date" className="input py-2" value={filters.to} onChange={(e) => apply({ to: e.target.value })} /></div>
                <select className="input w-auto py-2" value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value || null })}>
                    <option value="">All statuses</option><option value="paid">Paid</option><option value="pending">Pending</option><option value="failed">Failed</option>
                </select>
                <select className="input w-auto py-2" value={filters.type ?? ''} onChange={(e) => apply({ type: e.target.value || null })}>
                    <option value="">All types</option><option value="subscription">Parent plans</option><option value="licence">Licence fees</option>
                </select>
                <FilterSelect value={filters.centre} options={centres} onChange={(v) => apply({ centre: v })} />
                <form onSubmit={(e) => { e.preventDefault(); apply({}); }} className="flex min-w-[220px] flex-1 gap-2">
                    <input className="input py-2" placeholder="Reference, parent or email" value={q} onChange={(e) => setQ(e.target.value)} />
                    <button className="btn-ghost btn-sm">Search</button>
                </form>
                <a href={exportUrl} className="btn-sky btn-sm">⬇ Export CSV</a>
            </div>

            <div className="mt-4 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Tile label="Collected" value={cents(totals.paid_cents)} sub={`${totals.paid_count} payments · ${day(filters.from)} – ${day(filters.to)}`} />
                <Tile label="Parent plans" value={cents(totals.subscription_cents)} sub={`${cents(totals.renewal_cents)} from auto-renewals`} />
                <Tile label="Licence fees" value={cents(totals.licence_cents)} />
                <Tile label="Needs attention" value={`${totals.failed_count} failed · ${totals.pending_count} pending`} sub="Failed card renewals and unfinished checkouts" />
            </div>

            <div className="mt-4 grid gap-4 xl:grid-cols-4">
                <section className="card overflow-x-auto p-0 xl:col-span-3">
                    {payments.data.length === 0 ? <div className="p-6"><Empty emoji="🧾">No payments in this period.</Empty></div> : (
                        <table className="w-full text-left text-sm">
                            <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                                <tr><th className="px-4 py-3">Reference</th><th className="px-4 py-3">Payer</th><th className="px-4 py-3">For</th><th className="px-4 py-3">Amount</th><th className="px-4 py-3">Status</th><th className="px-4 py-3" /></tr>
                            </thead>
                            <tbody>{payments.data.map((p) => (
                                <tr key={p.id} className="border-t border-slate-100 align-top">
                                    <td className="whitespace-nowrap px-4 py-3"><div className="font-mono font-bold">{p.reference}</div><div className="text-xs text-slate-500">{day(p.paid_at ?? p.created_at)}</div></td>
                                    <td className="px-4 py-3"><div className="font-bold">{p.payer?.name}</div><div className="text-xs text-slate-500">{p.payer?.email}</div></td>
                                    <td className="min-w-[220px] px-4 py-3">
                                        <div>{p.type === 'licence' ? '🏫 ' : '🎒 '}{p.description}</div>
                                        <div className="text-xs text-slate-500">{[p.centres.join(', '), p.method_label, p.is_renewal && 'auto-renewal', p.failure_reason].filter(Boolean).join(' · ')}</div>
                                    </td>
                                    <td className="whitespace-nowrap px-4 py-3 font-bold">{cents(p.amount_cents)}</td>
                                    <td className="px-4 py-3"><span className={`chip ${TONE[p.status]}`}>{p.status}</span></td>
                                    <td className="px-4 py-3 text-right">{p.type === 'subscription' && p.status !== 'paid' && <button className="text-sm font-bold text-sky-600" onClick={() => setRecording(p)}>Record payment</button>}</td>
                                </tr>
                            ))}</tbody>
                        </table>
                    )}
                    {payments.links?.length > 3 && (
                        <div className="flex flex-wrap gap-1 border-t p-3">{payments.links.map((l, i) => (
                            <Link key={i} href={l.url ?? '#'} preserveScroll className={`rounded-lg px-3 py-1 text-sm ${l.active ? 'bg-slate-800 text-white' : 'text-slate-600'} ${l.url ? '' : 'pointer-events-none opacity-40'}`}>{l.label.replace('&laquo;', '«').replace('&raquo;', '»')}</Link>
                        ))}</div>
                    )}
                </section>
                <section className="card">
                    <h2 className="mb-1 text-xl font-extrabold">Parent plans by centre</h2>
                    <p className="mb-3 text-sm text-slate-500">Paid in this period, by each child's centre at the time of payment. This is the base for royalty settlement (Release 1B).</p>
                    {byCentre.length === 0 ? <p className="text-sm text-slate-500">Nothing yet.</p> : (
                        <ul className="divide-y">{byCentre.map((r) => (
                            <li key={r.centre.code} className="flex justify-between py-2"><span><b>{r.centre.code}</b> {r.centre.name}<div className="text-xs text-slate-500">{r.students} students</div></span><b>{cents(r.amount_cents)}</b></li>
                        ))}</ul>
                    )}
                </section>
            </div>
            <RecordPayment payment={recording} onClose={() => setRecording(null)} />
        </StaffLayout>
    );
}
