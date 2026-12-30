import { useMemo, useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { Modal } from '../../Components/ui';
import { classTime } from '../../Components/LiveClassCard';

const TONE = { scheduled: 'bg-sky-100 text-sky-700', completed: 'bg-emerald-100 text-emerald-700', cancelled: 'bg-rose-100 text-rose-700' };

const toLocal = (iso) => {
    if (!iso) return { date: '', time: '' };
    const d = new Date(new Date(iso).toLocaleString('en-US', { timeZone: 'Asia/Kuala_Lumpur' }));
    const p = (n) => String(n).padStart(2, '0');
    return { date: `${d.getFullYear()}-${p(d.getMonth() + 1)}-${p(d.getDate())}`, time: `${p(d.getHours())}:${p(d.getMinutes())}` };
};

/** Shared by "Schedule" here and "Edit" on the class page. */
export function SessionForm({ options, session, onDone }) {
    const start = toLocal(session?.starts_at);
    const form = useForm({
        title: session?.title ?? '', age_group: session?.age_group ?? Object.keys(options.tiers)[0], learning_module_id: session?.module?.id ?? '',
        date: start.date, time: start.time || '16:00', duration_minutes: session?.duration_minutes ?? 60, capacity: session?.capacity ?? 30,
        trainer_id: session?.trainer?.id ?? '', meeting_url: session?.meeting_url ?? '', notes: session?.notes ?? '',
        centre_ids: session?.centres?.map((c) => c.id) ?? options.centres.filter((c) => c.status === 'active').map((c) => c.id),
    });
    const modules = useMemo(() => options.modules.filter((m) => m.tier === form.data.age_group), [form.data.age_group, options.modules]);
    const e = form.errors;
    const err = (k) => e[k] && <p className="mt-1 text-sm font-bold text-rose-500">{e[k]}</p>;
    const submit = (ev) => {
        ev.preventDefault();
        const opts = { preserveScroll: true, onSuccess: () => onDone?.() };
        session ? form.put(route('live-classes.update', session.id), opts) : form.post(route('live-classes.store'), opts);
    };
    const onModule = (id) => {
        const m = modules.find((x) => String(x.id) === String(id));
        form.setData({ ...form.data, learning_module_id: id, title: form.data.title || (m ? `Month ${m.sequence}: ${m.title} (Interact & Learn)` : '') });
    };
    return (
        <form onSubmit={submit} className="grid gap-3 md:grid-cols-2">
            <div><label className="label">Age group</label><select className="input" value={form.data.age_group} onChange={(ev) => form.setData({ ...form.data, age_group: ev.target.value, learning_module_id: '' })}>{Object.entries(options.tiers).map(([k, t]) => <option key={k} value={k}>{t.emoji} {t.name} ({t.ages})</option>)}</select></div>
            <div><label className="label">Module (optional)</label><select className="input" value={form.data.learning_module_id} onChange={(ev) => onModule(ev.target.value)}><option value="">Any cohort in this age group</option>{modules.map((m) => <option key={m.id} value={m.id}>Month {m.sequence}: {m.emoji} {m.title}</option>)}</select>
                <p className="mt-1 text-xs text-slate-500">With a module, only cohorts on that module on the day are invited.</p>{err('learning_module_id')}</div>
            <div className="md:col-span-2"><label className="label">Title</label><input className="input" maxLength={120} value={form.data.title} onChange={(ev) => form.setData('title', ev.target.value)} />{err('title')}</div>
            <div className="grid grid-cols-3 gap-2 md:col-span-2">
                <div><label className="label">Date</label><input type="date" className="input" value={form.data.date} onChange={(ev) => form.setData('date', ev.target.value)} />{err('date')}</div>
                <div><label className="label">Time (MYT)</label><input type="time" className="input" value={form.data.time} onChange={(ev) => form.setData('time', ev.target.value)} />{err('time')}</div>
                <div><label className="label">Minutes</label><input type="number" min="15" max="180" className="input" value={form.data.duration_minutes} onChange={(ev) => form.setData('duration_minutes', Number(ev.target.value))} /></div>
            </div>
            <div className="grid grid-cols-2 gap-2 md:col-span-2">
                <div><label className="label">Trainer</label><select className="input" value={form.data.trainer_id} onChange={(ev) => form.setData('trainer_id', ev.target.value)}><option value="">Not set yet</option>{options.trainers.map((t) => <option key={t.id} value={t.id}>{t.name}{t.role === 'teacher' ? ' (teacher)' : ''}</option>)}</select>{err('trainer_id')}</div>
                <div><label className="label">Capacity</label><input type="number" min="1" max="500" className="input" value={form.data.capacity} onChange={(ev) => form.setData('capacity', Number(ev.target.value))} />{err('capacity')}</div>
            </div>
            <div className="md:col-span-2"><label className="label">Meeting link</label><input className="input" placeholder="https://meet.google.com/abc-defg-hij" value={form.data.meeting_url} onChange={(ev) => form.setData('meeting_url', ev.target.value)} />
                <p className="mt-1 text-xs text-slate-500">Create the meeting in Google Calendar (or Zoom / Teams) and paste its link. Children and parents see it only for classes they're booked on.</p>{err('meeting_url')}</div>
            <div className="md:col-span-2">
                <label className="label">Centres</label>
                <div className="flex flex-wrap gap-2">{options.centres.map((c) => (
                    <label key={c.id} className={`flex cursor-pointer items-center gap-2 rounded-xl border-2 px-3 py-1.5 text-sm ${form.data.centre_ids.includes(c.id) ? 'border-sky-300 bg-sky-50' : 'border-slate-100'}`}>
                        <input type="checkbox" checked={form.data.centre_ids.includes(c.id)} onChange={(ev) => form.setData('centre_ids', ev.target.checked ? [...form.data.centre_ids, c.id] : form.data.centre_ids.filter((x) => x !== c.id))} />
                        <b>{c.code}</b> {c.name}{c.status !== 'active' ? ` (${c.status})` : ''}
                    </label>
                ))}</div>{err('centre_ids')}
            </div>
            <div className="md:col-span-2"><label className="label">Notes for parents (optional)</label><textarea className="input" rows="2" maxLength={1000} placeholder="e.g. Have the Three Jars worksheet ready" value={form.data.notes} onChange={(ev) => form.setData('notes', ev.target.value)} /></div>
            <div className="md:col-span-2"><button className="btn-primary" disabled={form.processing}>{session ? 'Save changes' : 'Schedule class'}</button></div>
        </form>
    );
}

function Trainers({ trainers }) {
    const form = useForm({ name: '', email: '' });
    return (
        <section className="card mt-6">
            <h2 className="text-xl font-extrabold">🧑‍🏫 Trainers</h2>
            <p className="mb-3 text-sm text-slate-500">Trainers run live classes and take the register. Centre teachers can also be chosen as trainers.</p>
            <div className="mb-3 flex flex-wrap gap-2">{trainers.map((t) => <span key={t.id} className="chip bg-slate-100">{t.name}{t.role === 'teacher' ? ' · teacher' : ''}</span>)}</div>
            <form className="flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); form.post(route('live-classes.trainers'), { preserveScroll: true, onSuccess: () => form.reset() }); }}>
                <input className="input w-56" placeholder="Name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                <input className="input w-64" type="email" placeholder="Email" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} />
                <button className="btn-sky btn-sm" disabled={form.processing}>Add trainer</button>
            </form>
            {Object.values(form.errors).map((m) => <p key={m} className="mt-1 text-sm font-bold text-rose-500">{m}</p>)}
        </section>
    );
}

export default function LiveClasses({ sessions, when, options }) {
    const [creating, setCreating] = useState(false);
    return (
        <AdminLayout title="Live classes">
            <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                <p className="max-w-2xl text-slate-600">Week 3 of every module is a live online class. Schedule it for an age group and the centres taking part; the class list fills itself from their cohorts, and children beyond the capacity go on a waitlist.</p>
                <button className="btn-primary" onClick={() => setCreating(true)}>+ Schedule a class</button>
            </div>
            <div className="mb-3 flex gap-2">
                {[['upcoming', 'Upcoming'], ['past', 'Past']].map(([k, l]) => <button key={k} className={when === k ? 'btn-sky btn-sm' : 'btn-ghost btn-sm'} onClick={() => router.get(route('live-classes.index'), { when: k }, { preserveState: true })}>{l}</button>)}
            </div>
            <div className="card overflow-x-auto p-0">
                {sessions.data.length === 0 ? <p className="p-6 text-slate-500">No {when} classes.</p> : (
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500"><tr><th className="px-4 py-3">When (MYT)</th><th className="px-4 py-3">Class</th><th className="px-4 py-3">Centres</th><th className="px-4 py-3">Trainer</th><th className="px-4 py-3">Places</th><th className="px-4 py-3">Status</th><th /></tr></thead>
                        <tbody>{sessions.data.map((s) => (
                            <tr key={s.id} className="border-t border-slate-100">
                                <td className="whitespace-nowrap px-4 py-3 font-bold">{classTime(s.starts_at)}<div className="text-xs font-normal text-slate-500">{s.duration_minutes} min</div></td>
                                <td className="px-4 py-3"><div className="font-bold">{s.module?.emoji} {s.title}</div><div className="text-xs text-slate-500">{options.tiers[s.age_group]?.name}{s.has_link ? ` · ${s.provider_label}` : ' · ⚠️ no link yet'}</div></td>
                                <td className="px-4 py-3">{s.centres.map((c) => c.code).join(', ')}</td>
                                <td className="px-4 py-3">{s.trainer?.name ?? <span className="text-amber-700">⚠️ not set</span>}</td>
                                <td className="px-4 py-3">{s.invited_count}/{s.capacity}{s.waitlist_count ? <span className="text-amber-700"> · {s.waitlist_count} waiting</span> : ''}{s.status === 'completed' ? <div className="text-xs text-emerald-700">{s.present_count} attended</div> : null}</td>
                                <td className="px-4 py-3"><span className={`chip ${TONE[s.status]}`}>{s.status}</span></td>
                                <td className="px-4 py-3 text-right"><Link href={route('live-classes.show', s.id)} className="btn-ghost btn-sm">Open</Link></td>
                            </tr>
                        ))}</tbody>
                    </table>
                )}
            </div>
            <Trainers trainers={options.trainers} />
            <Modal wide open={creating} onClose={() => setCreating(false)} title="Schedule a live class">
                <SessionForm options={options} onDone={() => setCreating(false)} />
            </Modal>
        </AdminLayout>
    );
}
