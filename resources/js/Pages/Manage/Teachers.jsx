import { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { Field, FilterSelect } from '../../Components/staff';
import { Empty, Modal } from '../../Components/ui';

function TeacherForm({ teacher, centres, defaultCentre, onClose }) {
    const form = useForm({ name: teacher?.name ?? '', email: teacher?.email ?? '', phone: teacher?.phone ?? '', centre_id: teacher?.centre?.id ?? defaultCentre ?? centres[0]?.id ?? '' });
    const submit = (e) => {
        e.preventDefault();
        const opts = { onSuccess: onClose, preserveScroll: true };
        teacher ? form.put(route('manage.teachers.update', teacher.id), opts) : form.post(route('manage.teachers.store'), opts);
    };
    return (
        <form onSubmit={submit} className="space-y-3">
            <Field label="Full name" error={form.errors.name}><input className="input" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></Field>
            <Field label="Email (their login)" error={form.errors.email}><input type="email" className="input" value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} /></Field>
            <Field label="Phone" error={form.errors.phone}><input className="input" value={form.data.phone ?? ''} onChange={(e) => form.setData('phone', e.target.value)} /></Field>
            {centres.length > 1 && (
                <Field label="Centre" error={form.errors.centre_id} hint={teacher ? 'Moving a teacher to another centre removes their current cohorts.' : null}>
                    <select className="input" value={form.data.centre_id} onChange={(e) => form.setData('centre_id', e.target.value)}>
                        {centres.map((c) => <option key={c.id} value={c.id}>{c.code} · {c.name}</option>)}
                    </select>
                </Field>
            )}
            {!teacher && <p className="text-sm text-slate-500">A temporary password is shown once after saving. The teacher must change it at first login.</p>}
            <button className="btn-primary w-full" disabled={form.processing}>{teacher ? 'Save' : 'Add teacher'}</button>
        </form>
    );
}

function Assign({ teacher, cohorts, modules, onClose }) {
    const form = useForm({ cohort_ids: teacher.cohort_ids, module_ids: teacher.module_ids });
    const toggle = (key, id) => form.setData(key, form.data[key].includes(id) ? form.data[key].filter((x) => x !== id) : [...form.data[key], id]);
    const mine = cohorts.filter((c) => c.centre_id === teacher.centre?.id);
    return (
        <form onSubmit={(e) => { e.preventDefault(); form.put(route('manage.teachers.assign', teacher.id), { onSuccess: onClose, preserveScroll: true }); }}>
            <div className="label">Cohorts at {teacher.centre?.name}</div>
            {mine.length === 0 ? <p className="mb-4 text-sm text-slate-500">This centre has no cohorts yet.</p> : (
                <div className="mb-4 max-h-48 space-y-1 overflow-y-auto">
                    {mine.map((c) => (
                        <label key={c.id} className="flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-slate-50"><input type="checkbox" checked={form.data.cohort_ids.includes(c.id)} onChange={() => toggle('cohort_ids', c.id)} /> {c.name}</label>
                    ))}
                </div>
            )}
            <div className="label">Learning modules they teach</div>
            <div className="grid max-h-56 gap-1 overflow-y-auto sm:grid-cols-2">
                {modules.map((m) => (
                    <label key={m.id} className="flex items-center gap-2 rounded-lg px-2 py-1 hover:bg-slate-50"><input type="checkbox" checked={form.data.module_ids.includes(m.id)} onChange={() => toggle('module_ids', m.id)} /> {m.emoji} {m.number}. {m.title}</label>
                ))}
            </div>
            {Object.keys(form.errors).length > 0 && <p className="mt-2 text-sm font-bold text-rose-500">Some choices weren't valid for this teacher's centre.</p>}
            <button className="btn-primary mt-4 w-full" disabled={form.processing}>Save assignments</button>
        </form>
    );
}

export default function Teachers({ teachers, centres, cohorts, modules, filterCentre }) {
    const { auth } = usePage().props;
    const [editing, setEditing] = useState(null); // teacher | 'new'
    const [assigning, setAssigning] = useState(null);
    const cohortName = Object.fromEntries(cohorts.map((c) => [c.id, c.name]));
    const moduleName = Object.fromEntries(modules.map((m) => [m.id, `${m.emoji} ${m.number}`]));
    const canAdd = centres.length > 0;

    return (
        <StaffLayout title="Teachers" actions={canAdd && <button className="btn-primary btn-sm" onClick={() => setEditing('new')}>+ Add teacher</button>}>
            {centres.length > 1 && (
                <div className="mb-4"><FilterSelect value={filterCentre} options={centres} onChange={(id) => router.get(route('manage.teachers.index'), id ? { centre: id } : {}, { preserveState: true })} /></div>
            )}
            {!canAdd && <Empty emoji="🏫">{auth.user.role === 'licensee' ? 'Your centre has not been set up yet. Please contact HQ.' : 'Create a centre first.'}</Empty>}
            {canAdd && teachers.length === 0 && <Empty emoji="👩‍🏫">No teachers yet. Add your first teacher.</Empty>}
            {teachers.length > 0 && (
                <div className="card overflow-x-auto p-0">
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-slate-500"><tr><th className="p-3">Teacher</th>{centres.length > 1 && <th>Centre</th>}<th>Cohorts</th><th>Modules</th><th>Last login</th><th /></tr></thead>
                        <tbody>
                            {teachers.map((t) => (
                                <tr key={t.id} className={`border-t ${t.is_active ? '' : 'bg-slate-50 text-slate-400'}`}>
                                    <td className="p-3"><div className="font-bold">{t.name} {!t.is_active && <span className="chip ml-1 bg-slate-200 text-slate-600">Disabled</span>}</div><div className="text-xs">{t.email}{t.phone ? ` · ${t.phone}` : ''}</div></td>
                                    {centres.length > 1 && <td>{t.centre?.code}</td>}
                                    <td>{t.cohort_ids.length ? t.cohort_ids.map((id) => cohortName[id]).join(', ') : '—'}</td>
                                    <td>{t.module_ids.length ? t.module_ids.map((id) => moduleName[id]).join(' ') : '—'}</td>
                                    <td>{t.last_login_at ? new Date(t.last_login_at).toLocaleDateString('en-MY') : 'Never'}</td>
                                    <td className="p-3 text-right">
                                        <div className="flex flex-wrap justify-end gap-1">
                                            <button className="btn-ghost btn-sm" onClick={() => setAssigning(t)} disabled={!t.is_active}>Assign</button>
                                            <button className="btn-ghost btn-sm" onClick={() => setEditing(t)}>Edit</button>
                                            <button className="btn-ghost btn-sm" onClick={() => router.post(route('manage.teachers.password', t.id), {}, { preserveScroll: true })}>Reset password</button>
                                            <button className={`btn-sm btn ${t.is_active ? 'bg-rose-50 text-rose-600' : 'bg-emerald-50 text-emerald-700'}`} onClick={() => router.post(route('manage.teachers.toggle', t.id), {}, { preserveScroll: true })}>{t.is_active ? 'Disable' : 'Enable'}</button>
                                        </div>
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
            <Modal open={!!editing} onClose={() => setEditing(null)} title={editing === 'new' ? 'Add teacher' : 'Edit teacher'}>
                {editing && <TeacherForm teacher={editing === 'new' ? null : editing} centres={centres} defaultCentre={filterCentre} onClose={() => setEditing(null)} />}
            </Modal>
            <Modal open={!!assigning} onClose={() => setAssigning(null)} title={assigning ? `Assign ${assigning.name}` : ''}>
                {assigning && <Assign teacher={assigning} cohorts={cohorts} modules={modules} onClose={() => setAssigning(null)} />}
            </Modal>
        </StaffLayout>
    );
}
