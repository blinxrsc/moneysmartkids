import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { day } from '../../Components/staff';
import { Modal } from '../../Components/ui';

const STATUS = {
    current: ['bg-amber-100 text-amber-800', 'Now'],
    upcoming: ['bg-slate-100 text-slate-600', 'Upcoming'],
    past: ['bg-emerald-100 text-emerald-700', 'Done'],
    held: ['bg-rose-100 text-rose-700', 'On hold'],
    open_early: ['bg-sky-100 text-sky-700', 'Opened early'],
};
const AUDIENCE = { teacher: '🧑‍🏫 Teacher', parent: '👪 Parent' };

function OverrideForm({ entry, cohort, onClose }) {
    const o = entry?.override;
    const form = useForm({
        starts_on: o?.starts_on ?? entry?.starts_on ?? '', shift_following: o?.shift_following ?? true,
        held: o?.held ?? false, open_all: o?.open_all ?? false, note: o?.note ?? '',
    });
    if (!entry) return null;
    const save = (e) => { e.preventDefault(); form.put(route('cohorts.journey.override', [cohort.id, entry.module.id]), { preserveScroll: true, onSuccess: onClose }); };
    return (
        <Modal open={!!entry} onClose={onClose} title={`Month ${entry.sequence}: ${entry.module.title}`}>
            <form onSubmit={save} className="space-y-4">
                <div>
                    <label className="label">Start date</label>
                    <input type="date" className="input" value={form.data.starts_on} onChange={(e) => form.setData('starts_on', e.target.value)} />
                    <label className="mt-2 flex items-center gap-2 text-sm"><input type="checkbox" className="h-4 w-4" checked={form.data.shift_following} onChange={(e) => form.setData('shift_following', e.target.checked)} />
                        Move the following months by the same number of days (e.g. for a school holiday)</label>
                </div>
                <label className="flex items-start gap-2 rounded-xl bg-rose-50 p-3 text-sm"><input type="checkbox" className="mt-0.5 h-4 w-4" checked={form.data.held} onChange={(e) => form.setData({ ...form.data, held: e.target.checked, open_all: e.target.checked ? false : form.data.open_all })} />
                    <span><b>Hold this module.</b> Children can't open any of it until the hold is removed.</span></label>
                <label className="flex items-start gap-2 rounded-xl bg-sky-50 p-3 text-sm"><input type="checkbox" className="mt-0.5 h-4 w-4" checked={form.data.open_all} onChange={(e) => form.setData({ ...form.data, open_all: e.target.checked, held: e.target.checked ? false : form.data.held })} />
                    <span><b>Open all four weeks now</b>, whatever the dates.</span></label>
                <div><label className="label">Note (optional)</label><input className="input" placeholder="e.g. Hari Raya break" value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} /></div>
                {Object.values(form.errors).map((m) => <p key={m} className="text-sm font-bold text-rose-500">{m}</p>)}
                <div className="flex gap-2">
                    <button className="btn-primary flex-1" disabled={form.processing}>Save</button>
                    {o && <button type="button" className="btn-ghost" onClick={() => router.delete(route('cohorts.journey.reset', [cohort.id, entry.module.id]), { preserveScroll: true, onSuccess: onClose })}>Back to normal schedule</button>}
                </div>
            </form>
        </Modal>
    );
}

function Readiness({ content }) {
    const lessons = Object.values(content.kid_lessons).reduce((a, b) => a + b, 0);
    const items = [
        [content.kid_lessons[2] > 0, `${content.kid_lessons[2]} story lesson${content.kid_lessons[2] === 1 ? '' : 's'}`],
        [content.has_mission, 'home mission'],
        [content.has_game, 'game'],
        [content.questions >= 3, `${content.questions} quiz questions`],
    ];
    return (
        <div className="flex flex-wrap gap-1 text-xs">
            {items.map(([ok, label]) => <span key={label} className={`chip ${ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700'}`}>{ok ? '✓' : '✗'} {label}</span>)}
            {lessons > content.kid_lessons[2] && <span className="chip bg-slate-50 text-slate-600">+{lessons - content.kid_lessons[2]} other child content</span>}
        </div>
    );
}

export default function Journey({ cohort, tier, journey, current, canOverride, previewDays, backUrl }) {
    const [editing, setEditing] = useState(null);
    const [openId, setOpenId] = useState(current);
    const missing = journey.filter((e) => !e.module).length;

    return (
        <StaffLayout title="Learning journey">
            <Link href={backUrl} className="font-bold text-sky-600">⬅ Back</Link>
            <div className="card mt-3 flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div className="label">{cohort.centre?.code} · {cohort.centre?.name}</div>
                    <h1 className="text-2xl font-extrabold">{cohort.name}</h1>
                    <p className="text-slate-600">{tier?.emoji} {tier?.name} ({tier?.ages}) · starts {day(cohort.starts_on)} · {cohort.students_count} {cohort.students_count === 1 ? "student" : "students"}{cohort.teachers.length ? ` · ${cohort.teachers.join(', ')}` : ''}</p>
                    <p className="mt-1 text-sm text-slate-500">One module a month, in four weeks: class at the centre, story & mission, live class, then game & quiz. Teachers see each module's materials {previewDays} days before it starts.</p>
                </div>
                {canOverride && (
                    <div className="text-right">
                        <button className={cohort.journey_open ? 'btn-ghost btn-sm' : 'btn-sky btn-sm'} onClick={() => router.put(route('cohorts.journey.open-all', cohort.id), { open: !cohort.journey_open }, { preserveScroll: true })}>
                            {cohort.journey_open ? 'Back to monthly schedule' : 'Open every module now'}
                        </button>
                        {cohort.journey_open && <div className="mt-1 text-xs font-bold text-sky-700">HQ override: everything is open</div>}
                    </div>
                )}
            </div>

            {missing > 0 && (
                <p className="mt-4 rounded-2xl bg-amber-50 p-3 text-sm font-semibold text-amber-800">
                    ⚠️ {12 - missing} of 12 months have a published module for {tier?.name}. {canOverride ? <>Add the rest in <Link className="underline" href={route('admin.modules')}>Modules & content</Link> before this cohort reaches them.</> : 'HQ is adding the rest.'}
                </p>
            )}

            <ol className="mt-4 space-y-3">
                {journey.map((e) => {
                    const [tone, label] = STATUS[e.status] ?? STATUS.upcoming;
                    const expanded = openId === e.sequence;
                    return (
                        <li key={e.sequence} className={`card py-4 ${e.status === 'current' ? 'ring-4 ring-amber-200' : ''}`}>
                            <div className="flex flex-wrap items-center gap-3">
                                <div className="grid h-12 w-12 shrink-0 place-items-center rounded-2xl bg-slate-100 font-display text-xl font-extrabold">{e.sequence}</div>
                                <div className="min-w-0 flex-1">
                                    {e.module ? (
                                        <button className="text-left" onClick={() => setOpenId(expanded ? null : e.sequence)}>
                                            <div className="font-display text-lg font-extrabold">{e.module.emoji} {e.module.title}</div>
                                        </button>
                                    ) : <div className="font-display text-lg font-extrabold text-slate-400">No module yet for month {e.sequence}</div>}
                                    <div className="text-sm text-slate-500">{day(e.starts_on)} – {day(e.ends_on)}{e.override?.note ? ` · ${e.override.note}` : ''}</div>
                                </div>
                                {e.module && <span className={`chip ${tone}`}>{label}{e.status === 'current' && e.current_week ? ` · Week ${e.current_week}` : ''}</span>}
                                {e.override && <span className="chip bg-violet-100 text-violet-700" title="Changed by HQ">HQ change</span>}
                                {canOverride && e.module && <button className="text-sm font-bold text-sky-600" onClick={() => setEditing(e)}>Change</button>}
                            </div>

                            {e.module && (
                                <div className="mt-3 grid gap-2 sm:grid-cols-4">
                                    {Object.values(e.weeks).map((w) => (
                                        <div key={w.week} className={`rounded-xl p-2 text-sm ${e.current_week === w.week && e.status === 'current' ? 'bg-amber-50' : 'bg-slate-50'}`}>
                                            <div className="flex justify-between text-xs font-bold text-slate-500"><span>Week {w.week} · {day(w.starts_on)}</span><span>{w.open ? '✓ open' : '🔒'}</span></div>
                                            <div className="font-bold">{w.emoji} {w.title}</div>
                                            <div className="text-xs text-slate-500">{w.mode}</div>
                                            {e.module.week_notes?.[w.week] && <div className="mt-1 text-xs text-slate-600">{e.module.week_notes[w.week]}</div>}
                                        </div>
                                    ))}
                                </div>
                            )}

                            {e.module && expanded && (
                                <div className="mt-3 grid gap-3 lg:grid-cols-2">
                                    <div>
                                        <div className="label">Child content ready</div>
                                        <Readiness content={e.content} />
                                    </div>
                                    <div>
                                        <div className="label">Teacher and parent materials</div>
                                        {!e.teacher_open ? <p className="text-sm text-slate-500">Opens {previewDays} days before the module starts ({e.materials_count} item{e.materials_count === 1 ? '' : 's'}).</p>
                                            : e.materials.length === 0 ? <p className="text-sm text-slate-500">None uploaded yet.</p> : (
                                                <ul className="space-y-1 text-sm">{e.materials.map((m) => (
                                                    <li key={m.id} className="rounded-lg bg-slate-50 p-2">
                                                        <span className="font-bold">W{m.week} · {m.title}</span> <span className="text-xs text-slate-500">{AUDIENCE[m.audience]}</span>
                                                        {m.media ? <a className="ml-2 font-bold text-sky-600" href={m.media} target="_blank" rel="noreferrer">Open ↗</a> : m.body && <p className="mt-1 whitespace-pre-line text-slate-600">{m.body}</p>}
                                                    </li>
                                                ))}</ul>
                                            )}
                                    </div>
                                </div>
                            )}
                        </li>
                    );
                })}
            </ol>
            {editing && <OverrideForm key={editing.sequence} entry={editing} cohort={cohort} onClose={() => setEditing(null)} />}
        </StaffLayout>
    );
}
