import { Link, useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { bp, date, Empty, rm, StatusChip } from '../../Components/ui';

const tabs = ['approved', 'awaiting_parent', 'cooling_off', 'fulfilled', 'declined', 'cancelled'];

function Fulfil({ r }) {
    const form = useForm({ payout_reference: '' });
    return (
        <form className="mt-3 flex gap-2" onSubmit={(e) => { e.preventDefault(); form.post(route('admin.redemptions.fulfil', r.id), { preserveScroll: true }); }}>
            <input className="input" placeholder={r.reward_type === 'gold' ? 'Gold partner transaction ID' : r.reward_type === 'cash' ? 'Bank transfer reference' : 'Voucher code / receipt no.'}
                value={form.data.payout_reference} onChange={(e) => form.setData('payout_reference', e.target.value)} />
            <button className="btn-primary btn-sm shrink-0" disabled={form.processing}>Mark paid</button>
        </form>
    );
}

export default function Redemptions({ status, counts, redemptions }) {
    return (
        <AdminLayout title="Payouts">
            <div className="mb-4 flex flex-wrap gap-2">
                {tabs.map((t) => (
                    <Link key={t} href={route('admin.redemptions', { status: t })} className={`chip px-4 py-2 text-sm ${status === t ? 'bg-slate-900 text-white' : 'bg-white'}`}>
                        {t.replace('_', ' ')} ({counts[t] || 0})
                    </Link>
                ))}
            </div>
            {status === 'approved' && <p className="mb-4 text-slate-600">Parents have approved these. Pay each one (bank transfer, gold partner, voucher or charity), then enter the reference.</p>}
            {redemptions.length === 0 ? <Empty emoji="✨">Nothing here.</Empty> : (
                <div className="grid gap-4 lg:grid-cols-2">
                    {redemptions.map((r) => (
                        <div key={r.id} className="card">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <div className="font-display text-xl font-extrabold">{r.reward.emoji} {r.reward.label}{r.choice ? ` · ${r.choice}` : ''}</div>
                                    <div className="font-bold">{rm(r.rm_value)} <span className="text-slate-500">({bp(r.points)})</span>{r.gold_grams ? ` · ${r.gold_grams} g gold` : ''}</div>
                                </div>
                                <StatusChip status={r.status} />
                            </div>
                            <div className="mt-3 rounded-xl bg-slate-50 p-3 text-sm">
                                <div><b>Child:</b> {r.child.avatar} {r.child.name}</div>
                                <div><b>Parent:</b> {r.parent.name} · {r.parent.email}{r.parent.phone ? ` · ${r.parent.phone}` : ''}</div>
                                {r.payout_details && <div className="mt-1 whitespace-pre-line"><b>Pay to:</b> {r.payout_details}</div>}
                                <div className="mt-1 text-slate-500">Requested {date(r.created_at)}{r.approved_at ? ` · approved ${date(r.approved_at)}` : ''}{r.fulfilled_at ? ` · paid ${date(r.fulfilled_at)} (${r.payout_reference})` : ''}</div>
                            </div>
                            {r.status === 'approved' && <Fulfil r={r} />}
                        </div>
                    ))}
                </div>
            )}
        </AdminLayout>
    );
}
