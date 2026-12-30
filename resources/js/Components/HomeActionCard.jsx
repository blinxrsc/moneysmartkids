import { useState } from 'react';
import { router } from '@inertiajs/react';

const TONE = { assigned: 'bg-slate-100 text-slate-700', in_progress: 'bg-sky-100 text-sky-700', submitted: 'bg-amber-100 text-amber-800', parent_verified: 'bg-violet-100 text-violet-700', completed: 'bg-emerald-100 text-emerald-700' };
const shortDate = (d) => (d ? new Date(d.length === 10 ? d + 'T00:00:00' : d).toLocaleDateString('en-MY', { day: 'numeric', month: 'short' }) : '');
const EVIDENCE = { none: null, note: '✏️ Write a note', photo: '📷 Add a photo', photo_or_note: '📷 Add a photo or ✏️ a note' };

/** The URS FR-016 steps as a row of dots. */
export function Timeline({ steps }) {
    return (
        <ol className="flex flex-wrap items-center gap-1 text-xs">
            {steps.map((s, i) => (
                <li key={s.key} className="flex items-center gap-1">
                    <span className={`rounded-full px-2 py-0.5 font-bold ${s.skipped ? 'bg-slate-50 text-slate-300 line-through' : s.at ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-100 text-slate-400'}`} title={s.at ? shortDate(s.at) : ''}>{s.at && !s.skipped ? '✓ ' : ''}{s.label}</span>
                    {i < steps.length - 1 && <span className="text-slate-300">›</span>}
                </li>
            ))}
        </ol>
    );
}

/** Kid view: tick the checklist, add a note or photo, send to the parent. */
export function KidHomeAction({ a }) {
    const [note, setNote] = useState(a.note ?? '');
    const [photo, setPhoto] = useState(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState(null);
    const editable = ['assigned', 'in_progress'].includes(a.status);
    const allTicked = a.checklist.every((c) => c.done);
    const submit = () => router.post(route('kid.home-actions.submit', a.id), { note, photo }, {
        forceFormData: true, preserveScroll: true, onStart: () => { setBusy(true); setError(null); }, onFinish: () => setBusy(false),
        onError: (e) => setError(Object.values(e)[0]),
    });
    return (
        <div className="rounded-3xl bg-gradient-to-br from-amber-100 to-pink-100 p-6 shadow-soft">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="font-display text-2xl font-extrabold">🏠 {a.title}</div>
                    {a.objective && <div className="font-bold text-amber-800">{a.objective}</div>}
                </div>
                <span className={`chip ${TONE[a.status]}`}>{a.status_label}</span>
            </div>
            {a.instructions && <p className="mt-3 text-lg font-semibold">{a.instructions}</p>}
            <div className="mt-2 text-sm font-bold text-slate-600">
                {a.due_on && <span className={a.overdue ? 'text-rose-600' : ''}>📅 Do it by {shortDate(a.due_on)}{a.overdue ? ' (late!)' : ''}</span>}
                {a.points > 0 && <span className="ml-3 text-amber-700">🪙 +{a.points} BP when it's checked</span>}
            </div>
            {a.return_comment && editable && <p className="mt-3 rounded-2xl bg-white p-3 font-bold text-rose-600">💬 Your {a.returned_by} says: {a.return_comment}</p>}

            {a.checklist.length > 0 && (
                <ul className="mt-4 space-y-2">
                    {a.checklist.map((c, i) => (
                        <li key={i}>
                            <label className={`flex items-center gap-3 rounded-2xl bg-white p-3 text-lg font-bold ${editable ? 'cursor-pointer' : ''}`}>
                                <input type="checkbox" className="h-6 w-6 accent-emerald-500" checked={c.done} disabled={!editable}
                                    onChange={(e) => router.post(route('kid.home-actions.toggle', a.id), { index: i, done: e.target.checked }, { preserveScroll: true, preserveState: true })} />
                                <span className={c.done ? 'text-slate-400 line-through' : ''}>{c.text}</span>
                            </label>
                        </li>
                    ))}
                </ul>
            )}

            {editable ? (
                <div className="mt-4 space-y-3">
                    {EVIDENCE[a.evidence] && <div className="text-sm font-extrabold uppercase text-slate-500">{EVIDENCE[a.evidence]}</div>}
                    {['note', 'photo_or_note'].includes(a.evidence) && <textarea className="input" rows="2" maxLength={500} placeholder="Tell your parent what you did" value={note} onChange={(e) => setNote(e.target.value)} />}
                    {['photo', 'photo_or_note'].includes(a.evidence) && (
                        <label className="flex cursor-pointer items-center gap-3 rounded-2xl border-4 border-dashed border-white bg-white/60 p-3 font-bold">
                            <span className="text-3xl">📷</span>
                            <span>{photo ? photo.name : a.has_photo ? 'Photo added. Choose another to replace it.' : 'Take or choose a photo of your work (no faces needed)'}</span>
                            <input type="file" accept="image/*" capture="environment" hidden onChange={(e) => setPhoto(e.target.files[0] ?? null)} />
                        </label>
                    )}
                    {error && <p className="font-bold text-rose-600">{error}</p>}
                    <button className="btn-coin w-full" disabled={busy || !allTicked} onClick={submit}>{allTicked ? 'I did it! Send to my parent 📨' : 'Tick every step first ☝️'}</button>
                </div>
            ) : (
                <div className="mt-4 rounded-2xl bg-white p-3 text-center font-bold">
                    {a.status === 'submitted' && '⏳ Waiting for your parent to check'}
                    {a.status === 'parent_verified' && '⏳ Your parent said yes! Your teacher is checking next'}
                    {a.status === 'completed' && `✅ Done! You earned ${a.points_awarded} BP${a.teacher_comment ? ` · Teacher: ${a.teacher_comment}` : ''}`}
                </div>
            )}
            <div className="mt-4"><Timeline steps={a.timeline} /></div>
        </div>
    );
}

/** Parent / teacher view, with the evidence and the buttons passed in. */
export function ReviewCard({ a, children }) {
    return (
        <div className="rounded-2xl bg-slate-50 p-4">
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="font-bold">{a.child ? `${a.child.avatar} ${a.child.name} · ` : ''}🏠 {a.title}</div>
                    <div className="text-xs text-slate-500">{a.module?.emoji} {a.module?.title}{a.due_on ? ` · due ${shortDate(a.due_on)}` : ''}{a.late ? ' · sent late' : ''}{a.points ? ` · ${a.points} BP` : ''}</div>
                </div>
                <span className={`chip ${TONE[a.status]}`}>{a.status_label}</span>
            </div>
            {a.instructions && <p className="mt-2 text-sm text-slate-600">{a.instructions}</p>}
            {a.checklist.length > 0 && <ul className="mt-2 text-sm">{a.checklist.map((c, i) => <li key={i}>{c.done ? '✅' : '⬜'} {c.text}</li>)}</ul>}
            {a.note && <p className="mt-2 rounded-xl bg-white p-2 text-sm">✏️ “{a.note}”</p>}
            {a.photo_url && <a href={a.photo_url} target="_blank" rel="noreferrer"><img src={a.photo_url} alt="Evidence" className="mt-2 max-h-56 rounded-xl" /></a>}
            {a.photo_deleted && <p className="mt-2 text-xs text-slate-400">The photo was deleted after the retention period.</p>}
            {a.return_comment && ['assigned', 'in_progress'].includes(a.status) && <p className="mt-2 text-xs font-bold text-rose-600">Sent back by the {a.returned_by}: {a.return_comment}</p>}
            {a.teacher_comment && <p className="mt-2 text-xs font-bold text-violet-700">Teacher: {a.teacher_comment}</p>}
            <div className="mt-3"><Timeline steps={a.timeline} /></div>
            {children && <div className="mt-3">{children}</div>}
        </div>
    );
}

/** Approve / send-back buttons with a comment box. */
export function ReviewButtons({ approveLabel, onApprove, onSendBack, commentForApprove = false }) {
    const [mode, setMode] = useState(null);
    const [comment, setComment] = useState('');
    if (mode) {
        return (
            <div className="space-y-2">
                <input className="input py-2" autoFocus maxLength={250} placeholder={mode === 'back' ? 'What should they do again? (required)' : 'A short comment (optional)'} value={comment} onChange={(e) => setComment(e.target.value)} />
                <div className="flex gap-2">
                    <button className="btn-primary btn-sm" disabled={mode === 'back' && !comment.trim()} onClick={() => (mode === 'back' ? onSendBack(comment) : onApprove(comment))}>{mode === 'back' ? 'Send back' : approveLabel}</button>
                    <button className="btn-ghost btn-sm" onClick={() => setMode(null)}>Cancel</button>
                </div>
            </div>
        );
    }
    return (
        <div className="flex flex-wrap gap-2">
            <button className="btn-primary btn-sm" onClick={() => (commentForApprove ? setMode('ok') : onApprove(''))}>{approveLabel}</button>
            <button className="btn-ghost btn-sm" onClick={() => setMode('back')}>Send back</button>
        </div>
    );
}
