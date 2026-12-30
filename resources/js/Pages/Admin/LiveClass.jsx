import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { Modal } from '../../Components/ui';
import { classTime, PROVIDER_EMOJI } from '../../Components/LiveClassCard';
import { SessionForm } from './LiveClasses';

const ATT_TONE = { present: 'bg-emerald-500 text-white', late: 'bg-amber-400 text-amber-950', absent: 'bg-rose-500 text-white', excused: 'bg-slate-400 text-white' };

export default function LiveClass({ session: s, roster, cohorts, canEdit, canMark, attendanceOpen, statuses, options, backUrl }) {
    const [editing, setEditing] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const [reason, setReason] = useState('');
    const booked = roster.filter((r) => r.status !== 'waitlist');
    const waiting = roster.filter((r) => r.status === 'waitlist');
    const counts = Object.fromEntries(Object.keys(statuses).map((k) => [k, roster.filter((r) => r.status === k).length]));
    const ended = new Date(s.ends_at) < new Date();

    return (
        <StaffLayout title="Live class">
            <Link href={backUrl} className="font-bold text-sky-600">← Back</Link>
            <div className="card mt-3">
                <div className="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <div className="label">💬 Live online class · {options?.tiers?.[s.age_group]?.name ?? s.age_group}{s.module ? ` · Month ${s.module.sequence}` : ''}</div>
                        <h1 className="text-2xl font-extrabold">{s.module?.emoji} {s.title}</h1>
                        <p className="font-bold text-slate-700">{classTime(s.starts_at, { year: 'numeric' })} (Malaysia time) · {s.duration_minutes} min</p>
                        <p className="text-sm text-slate-500">{s.trainer ? `Trainer: ${s.trainer.name}` : '⚠️ No trainer yet'} · {s.centres.map((c) => `${c.code} ${c.name}`).join(', ')}</p>
                        {s.status === 'cancelled' && <p className="mt-1 font-bold text-rose-600">Cancelled: {s.cancel_reason}</p>}
                    </div>
                    <div className="flex flex-col items-end gap-2">
                        {s.meeting_url ? <a href={s.meeting_url} target="_blank" rel="noopener noreferrer" className="btn-primary btn-sm">{PROVIDER_EMOJI[s.provider]} Open {s.provider_label}</a> : <span className="chip bg-amber-100 text-amber-800">⚠️ No meeting link yet</span>}
                        {canEdit && <div className="flex gap-2"><button className="btn-ghost btn-sm" onClick={() => setEditing(true)}>Edit</button><button className="btn-ghost btn-sm text-rose-600" onClick={() => setCancelling(true)}>Cancel class</button></div>}
                    </div>
                </div>
                {s.notes && <p className="mt-3 rounded-xl bg-slate-50 p-3 text-sm">{s.notes}</p>}
                {s.status === 'scheduled' && <p className="mt-3 text-sm text-slate-500">Invited cohorts: {cohorts.length ? cohorts.map((c) => c.name).join(', ') : <b className="text-amber-700">none match yet (check the centres, age group and module)</b>}. The list updates until the class starts.</p>}
            </div>

            <div className="mt-4 grid gap-4 xl:grid-cols-4">
                <section className="card overflow-x-auto p-0 xl:col-span-3">
                    <div className="flex flex-wrap items-center justify-between gap-2 p-4">
                        <h2 className="text-xl font-extrabold">Register · {booked.length}/{s.capacity} booked{waiting.length ? ` · ${waiting.length} on the waitlist` : ''}</h2>
                        {canMark && s.status === 'scheduled' && ended && <button className="btn-primary btn-sm" onClick={() => window.confirm('Close the register? Children not marked will be recorded as absent.') && router.post(route('live-classes.close', s.id), {}, { preserveScroll: true })}>Close register</button>}
                    </div>
                    {canMark && !attendanceOpen && s.status === 'scheduled' && <p className="px-4 pb-3 text-sm text-slate-500">You can mark attendance from 15 minutes before the class starts.</p>}
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="px-4 py-2">Child</th><th className="px-4 py-2">Cohort</th><th className="px-4 py-2">Parent</th><th className="px-4 py-2">Attendance</th></tr></thead>
                        <tbody>{[...booked, ...waiting].map((r) => (
                            <tr key={r.child_id} className={`border-t border-slate-100 ${r.status === 'waitlist' ? 'bg-amber-50/40' : ''}`}>
                                <td className="px-4 py-2"><span className="text-xl">{r.avatar}</span> <b>{r.name}</b> <span className="text-xs text-slate-500">{r.age} yrs</span>{!r.has_access && <span className="chip ml-1 bg-rose-100 text-xs text-rose-700">plan not active</span>}</td>
                                <td className="px-4 py-2 text-slate-600">{r.centre} · {r.cohort}</td>
                                <td className="px-4 py-2 text-slate-600">{r.parent}{r.phone ? ` · ${r.phone}` : ''}</td>
                                <td className="px-4 py-2">
                                    {r.status === 'waitlist' ? <span className="chip bg-amber-100 text-amber-800">Waitlist</span> : canMark && attendanceOpen && s.status !== 'cancelled' ? (
                                        <div className="flex flex-wrap gap-1">{Object.entries(statuses).map(([k, l]) => (
                                            <button key={k} className={`rounded-lg px-2 py-1 text-xs font-bold ${r.status === k ? ATT_TONE[k] : 'bg-slate-100 text-slate-600'}`} onClick={() => router.post(route('live-classes.mark', s.id), { child_id: r.child_id, status: k }, { preserveScroll: true, preserveState: true })}>{l}</button>
                                        ))}</div>
                                    ) : <span className={`chip ${ATT_TONE[r.status] ?? 'bg-slate-100 text-slate-600'}`}>{statuses[r.status] ?? 'Invited'}</span>}
                                </td>
                            </tr>
                        ))}</tbody>
                    </table>
                    {roster.length === 0 && <p className="p-4 text-slate-500">Nobody is invited yet.</p>}
                </section>
                <aside className="card">
                    <h2 className="mb-2 font-extrabold">Attendance</h2>
                    <ul className="space-y-1 text-sm">{Object.entries(statuses).map(([k, l]) => <li key={k} className="flex justify-between"><span>{l}</span><b>{counts[k]}</b></li>)}
                        <li className="flex justify-between text-slate-500"><span>Not marked</span><b>{roster.filter((r) => r.status === 'invited').length}</b></li></ul>
                </aside>
            </div>

            {options && <Modal wide open={editing} onClose={() => setEditing(false)} title="Edit live class"><SessionForm options={options} session={s} onDone={() => setEditing(false)} /></Modal>}
            <Modal open={cancelling} onClose={() => setCancelling(false)} title="Cancel this class?">
                <p className="mb-3 text-sm text-slate-600">Parents of every booked child will get an email with your reason.</p>
                <input className="input" maxLength={200} placeholder="Reason, e.g. trainer unwell, new date to follow" value={reason} onChange={(e) => setReason(e.target.value)} />
                <button className="btn-primary mt-3 w-full" disabled={!reason.trim()} onClick={() => router.post(route('live-classes.cancel', s.id), { reason }, { preserveScroll: true, onSuccess: () => setCancelling(false) })}>Cancel class and email parents</button>
            </Modal>
        </StaffLayout>
    );
}
