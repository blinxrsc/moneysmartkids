import { useState } from 'react';
import { Link, router, useForm, usePage } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { CohortStatus, Field, FilterSelect } from '../../Components/staff';
import { Empty, Modal } from '../../Components/ui';

const thisMonth = () => new Date().toISOString().slice(0, 7);

function CohortForm({ cohort, centres, teachers, tiers, defaultCentre, onClose }) {
    const form = useForm({
        centre_id: cohort?.centre.id ?? defaultCentre ?? centres[0]?.id ?? '',
        name: cohort?.name ?? '', intake_month: cohort?.intake_month ?? thisMonth(), age_group: cohort?.age_group ?? Object.keys(tiers)[0],
        capacity: cohort?.capacity ?? '', status: cohort?.status ?? 'planned', notes: cohort?.notes ?? '', starts_on: cohort?.starts_on ?? '',
        teacher_ids: cohort?.teachers.map((t) => t.id) ?? [], lead_teacher_id: cohort?.teachers.find((t) => t.role === 'lead')?.id ?? '',
    });
    const centreTeachers = teachers.filter((t) => String(t.centre_id) === String(form.data.centre_id));
    const toggle = (id) => form.setData('teacher_ids', form.data.teacher_ids.includes(id) ? form.data.teacher_ids.filter((x) => x !== id) : [...form.data.teacher_ids, id]);
    const submit = (e) => {
        e.preventDefault();
        const opts = { onSuccess: onClose, preserveScroll: true };
        cohort ? form.put(route('manage.cohorts.update', cohort.id), opts) : form.post(route('manage.cohorts.store'), opts);
    };
    const e = form.errors;
    return (
        <form onSubmit={submit} className="grid gap-3 sm:grid-cols-2">
            {!cohort && centres.length > 1 && (
                <Field label="Centre" error={e.centre_id} className="sm:col-span-2">
                    <select className="input" value={form.data.centre_id} onChange={(ev) => form.setData({ ...form.data, centre_id: ev.target.value, teacher_ids: [], lead_teacher_id: '' })}>
                        {centres.map((c) => <option key={c.id} value={c.id}>{c.code} · {c.name}</option>)}
                    </select>
                </Field>
            )}
            <Field label="Intake month" error={e.intake_month}><input type="month" className="input" value={form.data.intake_month} onChange={(ev) => form.setData({ ...form.data, intake_month: ev.target.value, starts_on: '' })} /></Field>
            <Field label="First class day (optional)" error={e.starts_on}>
                <input type="date" className="input" min={`${form.data.intake_month}-01`} value={form.data.starts_on} onChange={(ev) => form.setData('starts_on', ev.target.value)} />
                <p className="mt-1 text-xs text-slate-500">The journey starts here: month 1 opens on this day, month 2 a month later. Leave empty to start on the 1st.</p>
            </Field>
            <Field label="Age group" error={e.age_group}>
                <select className="input" value={form.data.age_group} onChange={(ev) => form.setData('age_group', ev.target.value)}>
                    {Object.entries(tiers).map(([k, t]) => <option key={k} value={k}>{t.name} ({t.ages})</option>)}
                </select>
            </Field>
            <Field label="Name (optional)" hint="Leave empty to name it by month and age group." className="sm:col-span-2"><input className="input" value={form.data.name} onChange={(ev) => form.setData('name', ev.target.value)} /></Field>
            <Field label="Capacity" error={e.capacity}><input type="number" className="input" value={form.data.capacity ?? ''} onChange={(ev) => form.setData('capacity', ev.target.value)} /></Field>
            <Field label="Status" error={e.status}>
                <select className="input" value={form.data.status} onChange={(ev) => form.setData('status', ev.target.value)}>
                    <option value="planned">Planned</option><option value="active">Active</option><option value="completed">Completed</option>
                </select>
            </Field>
            <div className="sm:col-span-2">
                <div className="label">Teachers</div>
                {centreTeachers.length === 0 ? <p className="text-sm text-slate-500">No active teachers at this centre yet.</p> : (
                    <div className="space-y-1">
                        {centreTeachers.map((t) => (
                            <div key={t.id} className="flex items-center justify-between rounded-lg px-2 py-1 hover:bg-slate-50">
                                <label className="flex items-center gap-2"><input type="checkbox" checked={form.data.teacher_ids.includes(t.id)} onChange={() => toggle(t.id)} /> {t.name}</label>
                                {form.data.teacher_ids.includes(t.id) && (
                                    <label className="flex items-center gap-1 text-sm text-slate-500"><input type="radio" name="lead" checked={String(form.data.lead_teacher_id) === String(t.id)} onChange={() => form.setData('lead_teacher_id', t.id)} /> Lead</label>
                                )}
                            </div>
                        ))}
                    </div>
                )}
            </div>
            <Field label="Notes" className="sm:col-span-2"><textarea className="input" rows="2" value={form.data.notes ?? ''} onChange={(ev) => form.setData('notes', ev.target.value)} /></Field>
            <button className="btn-primary sm:col-span-2" disabled={form.processing}>{cohort ? 'Save cohort' : 'Create cohort'}</button>
        </form>
    );
}

export default function Cohorts({ cohorts, centres, teachers, tiers, filterCentre }) {
    const { auth } = usePage().props;
    const [editing, setEditing] = useState(null);
    const byMonth = cohorts.reduce((acc, c) => { (acc[c.intake_month] ||= []).push(c); return acc; }, {});
    const monthLabel = (ym) => new Date(ym + '-01T00:00:00').toLocaleDateString('en-MY', { month: 'long', year: 'numeric' });

    return (
        <StaffLayout title="Cohorts" actions={centres.length > 0 && <button className="btn-primary btn-sm" onClick={() => setEditing('new')}>+ New cohort</button>}>
            <p className="mb-4 text-slate-600">A cohort is one intake month and age group at a centre. New students join the cohort for the month they start.</p>
            {centres.length > 1 && (
                <div className="mb-4"><FilterSelect value={filterCentre} options={centres} onChange={(id) => router.get(route('manage.cohorts.index'), id ? { centre: id } : {}, { preserveState: true })} /></div>
            )}
            {centres.length === 0 && <Empty emoji="🏫">{auth.user.role === 'licensee' ? 'Your centre has not been set up yet. Please contact HQ.' : 'Create a centre first.'}</Empty>}
            {centres.length > 0 && cohorts.length === 0 && <Empty emoji="🗓️">No cohorts yet. Create one for this month's intake.</Empty>}
            {Object.entries(byMonth).map(([ym, list]) => (
                <section key={ym} className="mb-6">
                    <h2 className="mb-3 text-xl font-extrabold">{monthLabel(ym)}</h2>
                    <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
                        {list.map((c) => (
                            <div key={c.id} className="card">
                                <div className="flex items-start justify-between gap-2">
                                    <div>
                                        <div className="font-display text-lg font-extrabold">{tiers[c.age_group]?.emoji} {c.name}</div>
                                        {centres.length > 1 && <div className="text-sm text-slate-500">{c.centre.code} · {c.centre.name}</div>}
                                    </div>
                                    <CohortStatus status={c.status} />
                                </div>
                                <div className="mt-3 text-sm text-slate-600">
                                    <div>👩‍🏫 {c.teachers.length ? c.teachers.map((t) => t.name + (t.role === 'lead' ? ' (lead)' : '')).join(', ') : 'No teachers yet'}</div>
                                    <div>👥 Students: {c.students_count ?? 0}{c.capacity ? ` of ${c.capacity}` : ''}</div>
                                    <div>🗺️ Journey starts {c.starts_on ?? `${c.intake_month}-01`}{c.journey_open ? ' · all modules open (HQ)' : ''}</div>
                                    {c.notes && <div className="mt-1 italic">{c.notes}</div>}
                                </div>
                                <div className="mt-4 flex gap-2">
                                    <Link href={route('cohorts.journey', c.id)} className="btn-sky btn-sm">Journey</Link>
                                    <button className="btn-ghost btn-sm" onClick={() => setEditing(c)}>Edit</button>
                                    <button className="btn-sm btn bg-rose-50 text-rose-600" onClick={() => { if (window.confirm(`Delete ${c.name}?`)) router.delete(route('manage.cohorts.destroy', c.id), { preserveScroll: true }); }}>Delete</button>
                                </div>
                            </div>
                        ))}
                    </div>
                </section>
            ))}
            <Modal open={!!editing} onClose={() => setEditing(null)} title={editing === 'new' ? 'New cohort' : 'Edit cohort'}>
                {editing && <CohortForm cohort={editing === 'new' ? null : editing} centres={centres} teachers={teachers} tiers={tiers} defaultCentre={filterCentre} onClose={() => setEditing(null)} />}
            </Modal>
        </StaffLayout>
    );
}
