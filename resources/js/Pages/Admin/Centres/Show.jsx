import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import StaffLayout from '../../../Layouts/StaffLayout';
import { CentreStatus, CohortStatus, Detail, day, FeeStatus, Field, money, RoyaltyBar } from '../../../Components/staff';
import { Empty, Modal } from '../../../Components/ui';

function MarkPaid({ fee, onClose }) {
    const form = useForm({ payment_reference: '' });
    return (
        <Modal open={!!fee} onClose={onClose} title="Record bank transfer">
            {fee && (
                <form onSubmit={(e) => { e.preventDefault(); form.post(route('admin.fees.paid', fee.id), { onSuccess: onClose, preserveScroll: true }); }}>
                    <p className="mb-3 text-slate-600">{fee.reference} · {money(fee.amount)}</p>
                    <Field label="Bank transfer reference" error={form.errors.payment_reference || form.errors.fee}>
                        <input className="input" value={form.data.payment_reference} onChange={(e) => form.setData('payment_reference', e.target.value)} />
                    </Field>
                    <button className="btn-primary mt-4 w-full" disabled={form.processing}>Mark as paid</button>
                </form>
            )}
        </Modal>
    );
}

export default function Show({ centre, fees, teachers, cohorts, packages, audit }) {
    const [paying, setPaying] = useState(null);
    const [panel, setPanel] = useState(null); // 'status' | 'renew' | 'fee'
    const status = useForm({ status: centre.stored_status, reason: '' });
    const renew = useForm({ licence_package_id: centre.package?.id ?? packages[0]?.id ?? '' });
    const fee = useForm({ licence_package_id: centre.package?.id ?? packages[0]?.id ?? '', due_date: new Date(Date.now() + 14 * 864e5).toISOString().slice(0, 10) });
    const close = () => setPanel(null);

    return (
        <StaffLayout title={centre.name} actions={
            <div className="flex flex-wrap gap-2">
                <button className="btn-ghost btn-sm" onClick={() => setPanel('status')}>Change status</button>
                <button className="btn-ghost btn-sm" onClick={() => setPanel('renew')}>Renew licence</button>
                <Link href={route('admin.centres.edit', centre.id)} className="btn-sky btn-sm">Edit</Link>
            </div>
        }>
            <Link href={route('admin.centres.index')} className="font-bold text-sky-600">← All centres</Link>
            <div className="mt-2 flex flex-wrap items-center gap-3">
                <span className="chip bg-white text-slate-600">{centre.code}</span>
                <CentreStatus status={centre.status} />
                {centre.expiry_warning && <span className="chip bg-amber-100 text-amber-800">⚠️ Licence ends in {centre.days_to_expiry} days</span>}
            </div>

            <div className="mt-6 grid gap-6 xl:grid-cols-3">
                <section className="card xl:col-span-2">
                    <h2 className="mb-4 text-xl font-extrabold">Details</h2>
                    <dl className="grid gap-4 sm:grid-cols-3">
                        <Detail label="Company">{centre.company_name}</Detail>
                        <Detail label="SSM number">{centre.ssm_number}</Detail>
                        <Detail label="Phone">{centre.phone}</Detail>
                        <Detail label="Email">{centre.email}</Detail>
                        <Detail label="Location">{[centre.city, centre.state].filter(Boolean).join(', ')}</Detail>
                        <Detail label="Address">{centre.address}</Detail>
                        <Detail label="Bank">{centre.bank_name}</Detail>
                        <Detail label="Account holder">{centre.bank_account_name}</Detail>
                        <Detail label="Account number">{centre.bank_account_masked}</Detail>
                    </dl>
                    {centre.notes && <p className="mt-4 rounded-xl bg-slate-50 p-3 text-sm text-slate-600">📝 {centre.notes}</p>}
                </section>

                <section className="card">
                    <h2 className="mb-4 text-xl font-extrabold">Licence</h2>
                    <dl className="grid grid-cols-2 gap-4">
                        <Detail label="Package">{centre.package ? `${centre.package.name} (${money(centre.package.fee)})` : null}</Detail>
                        <Detail label="Outstanding"><span className={centre.outstanding > 0 ? 'text-rose-600' : ''}>{money(centre.outstanding)}</span></Detail>
                        <Detail label="Start">{day(centre.licence_start)}</Detail>
                        <Detail label="End">{day(centre.licence_end)}</Detail>
                    </dl>
                    <div className="mt-5"><div className="label">Royalty per student</div><RoyaltyBar hq={centre.royalty_hq_percent} centre={centre.royalty_centre_percent} /></div>
                    <div className="mt-5 border-t pt-4">
                        <div className="label">Owner</div>
                        {centre.owner ? (
                            <>
                                <div className="font-bold">{centre.owner.name}</div>
                                <div className="text-sm text-slate-600">{centre.owner.email}{centre.owner.phone ? ` · ${centre.owner.phone}` : ''}</div>
                                <button className="mt-2 text-sm font-bold text-sky-600" onClick={() => router.post(route('admin.centres.owner.password', centre.id), {}, { preserveScroll: true })}>Reset owner password</button>
                            </>
                        ) : <div className="text-slate-400">No owner yet. Add one with Edit.</div>}
                    </div>
                </section>
            </div>

            <section className="card mt-6">
                <div className="mb-3 flex items-center justify-between">
                    <h2 className="text-xl font-extrabold">Licence fees</h2>
                    <button className="btn-ghost btn-sm" onClick={() => setPanel('fee')}>+ Issue fee</button>
                </div>
                {fees.length === 0 ? <Empty emoji="🧾">No fees issued.</Empty> : (
                    <div className="overflow-x-auto">
                        <table className="w-full text-left text-sm">
                            <thead className="text-slate-500"><tr><th className="py-2">Reference</th><th>Description</th><th>Amount</th><th>Due</th><th>Status</th><th>Paid</th><th /></tr></thead>
                            <tbody>
                                {fees.map((f) => (
                                    <tr key={f.id} className="border-t">
                                        <td className="py-2 font-mono">{f.reference}</td><td>{f.description}</td><td className="font-bold">{money(f.amount)}</td><td>{day(f.due_date)}</td>
                                        <td><FeeStatus status={f.status} /></td>
                                        <td className="text-xs text-slate-500">{f.paid_at ? `${day(f.paid_at.slice(0, 10))} · ${f.paid_via} · ${f.payment_reference}` : ''}</td>
                                        <td className="text-right">
                                            {['unpaid', 'overdue'].includes(f.status) && (
                                                <span className="flex justify-end gap-2">
                                                    <button className="btn-primary btn-sm" onClick={() => setPaying(f)}>Mark paid</button>
                                                    <button className="btn-ghost btn-sm" onClick={() => router.post(route('admin.fees.cancel', f.id), {}, { preserveScroll: true })}>Cancel</button>
                                                </span>
                                            )}
                                        </td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                )}
            </section>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <section className="card">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-xl font-extrabold">Teachers ({teachers.length})</h2>
                        <Link href={route('manage.teachers.index', { centre: centre.id })} className="btn-ghost btn-sm">Manage</Link>
                    </div>
                    {teachers.length === 0 ? <Empty emoji="👩‍🏫">No teachers yet.</Empty> : (
                        <ul className="divide-y">{teachers.map((t) => (
                            <li key={t.id} className="flex justify-between py-2"><span className="font-semibold">{t.name}</span><span className="text-sm text-slate-500">{t.is_active ? t.email : 'Disabled'}</span></li>
                        ))}</ul>
                    )}
                </section>
                <section className="card">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-xl font-extrabold">Cohorts ({cohorts.length})</h2>
                        <Link href={route('manage.cohorts.index', { centre: centre.id })} className="btn-ghost btn-sm">Manage</Link>
                    </div>
                    {cohorts.length === 0 ? <Empty emoji="🗓️">No cohorts yet.</Empty> : (
                        <ul className="divide-y">{cohorts.map((c) => (
                            <li key={c.id} className="flex items-center justify-between py-2"><span className="font-semibold">{c.name}</span><span className="flex items-center gap-2 text-sm text-slate-500">{c.teachers_count} teachers <CohortStatus status={c.status} /></span></li>
                        ))}</ul>
                    )}
                </section>
            </div>

            <section className="card mt-6">
                <h2 className="mb-3 text-xl font-extrabold">Change history</h2>
                {audit.length === 0 ? <Empty emoji="📜">No changes recorded yet.</Empty> : (
                    <ul className="divide-y text-sm">{audit.map((a) => (
                        <li key={a.id} className="flex flex-wrap justify-between gap-2 py-2">
                            <span><b>{a.action.replace('centre.', '').replace('_', ' ')}</b> {a.changes && <span className="text-slate-500">{Object.entries(a.changes).map(([k, v]) => `${k}: ${typeof v === 'object' ? JSON.stringify(v) : v}`).join(' · ')}</span>}</span>
                            <span className="text-slate-400">{a.user?.name ?? 'System'} · {new Date(a.created_at).toLocaleString('en-MY')}</span>
                        </li>
                    ))}</ul>
                )}
            </section>

            <MarkPaid fee={paying} onClose={() => setPaying(null)} />

            <Modal open={panel === 'status'} onClose={close} title="Change centre status">
                <form onSubmit={(e) => { e.preventDefault(); status.post(route('admin.centres.status', centre.id), { onSuccess: close, preserveScroll: true }); }}>
                    <div className="grid grid-cols-2 gap-2">
                        {['pending', 'active', 'suspended', 'terminated'].map((s) => (
                            <button type="button" key={s} onClick={() => status.setData('status', s)} className={`rounded-xl border-2 p-3 font-bold capitalize ${status.data.status === s ? 'border-sky-500 bg-sky-50' : 'border-slate-100'}`}>{s}</button>
                        ))}
                    </div>
                    <Field label="Reason (saved in the change history)" className="mt-4"><input className="input" value={status.data.reason} onChange={(e) => status.setData('reason', e.target.value)} /></Field>
                    <p className="mt-2 text-xs text-slate-500">An active centre shows as Expired automatically once its licence end date passes.</p>
                    <button className="btn-primary mt-4 w-full" disabled={status.processing}>Save status</button>
                </form>
            </Modal>

            <Modal open={panel === 'renew'} onClose={close} title="Renew licence">
                <form onSubmit={(e) => { e.preventDefault(); renew.post(route('admin.centres.renew', centre.id), { onSuccess: close, preserveScroll: true }); }}>
                    <p className="mb-3 text-slate-600">Extends the licence by the package length (from the current end date if it hasn't passed yet) and issues the renewal fee.</p>
                    <Field label="Package" error={renew.errors.licence_package_id}>
                        <select className="input" value={renew.data.licence_package_id} onChange={(e) => renew.setData('licence_package_id', e.target.value)}>
                            {packages.map((p) => <option key={p.id} value={p.id}>{p.name} · {money(p.fee_cents / 100)} · {p.duration_months} months</option>)}
                        </select>
                    </Field>
                    <button className="btn-primary mt-4 w-full" disabled={renew.processing}>Renew and issue fee</button>
                </form>
            </Modal>

            <Modal open={panel === 'fee'} onClose={close} title="Issue licence fee">
                <form onSubmit={(e) => { e.preventDefault(); fee.post(route('admin.centres.fees.store', centre.id), { onSuccess: close, preserveScroll: true }); }}>
                    <Field label="Package" error={fee.errors.licence_package_id}>
                        <select className="input" value={fee.data.licence_package_id} onChange={(e) => fee.setData('licence_package_id', e.target.value)}>
                            {packages.map((p) => <option key={p.id} value={p.id}>{p.name} · {money(p.fee_cents / 100)}</option>)}
                        </select>
                    </Field>
                    <Field label="Due date" error={fee.errors.due_date} className="mt-4"><input type="date" className="input" value={fee.data.due_date} onChange={(e) => fee.setData('due_date', e.target.value)} /></Field>
                    <button className="btn-primary mt-4 w-full" disabled={fee.processing}>Issue fee</button>
                </form>
            </Modal>
        </StaffLayout>
    );
}
