import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import axios from 'axios';
import AdminLayout from '../../Layouts/AdminLayout';
import { day } from '../../Components/staff';
import { Modal } from '../../Components/ui';
import { coerce, downloadCsv, QUIZ_HEADER, quizFromRows, readTable, rowsToObjects } from '../../Components/sheets';

const VSTATUS = { draft: 'bg-slate-100 text-slate-700', review: 'bg-amber-100 text-amber-800', published: 'bg-emerald-100 text-emerald-700', superseded: 'bg-slate-100 text-slate-500', discarded: 'bg-rose-50 text-rose-500' };
const TABS = [['about', '📝 About'], ['weeks', '🗓️ Weeks 1–4'], ['quiz', '🧠 Quiz'], ['game', '🎮 Game'], ['preview', '👀 Preview'], ['versions', '🕘 Versions']];
const AUD_EMOJI = { kid: '🧒', parent: '👪', teacher: '🧑‍🏫' };

const mediaUrl = (l, storageUrl) => (l.media_path ? `${storageUrl}/${l.media_path}` : l.media_url || null);
const embedOf = (url) => (url && /youtube\.com|youtu\.be/.test(url) ? url.replace('watch?v=', 'embed/').replace('youtu.be/', 'www.youtube.com/embed/') : null);

function Field({ label, children, hint, error }) {
    return (
        <div>
            <label className="label">{label}</label>
            {children}
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            {error && <p className="mt-1 text-sm font-bold text-rose-500">{error}</p>}
        </div>
    );
}

function useUpload(moduleId) {
    const [progress, setProgress] = useState(null);
    const [error, setError] = useState(null);
    const upload = async (file, kind = 'lesson') => {
        setError(null); setProgress(0);
        const body = new FormData(); body.append('file', file); body.append('kind', kind);
        try {
            const { data } = await axios.post(route('admin.modules.upload', moduleId), body, { onUploadProgress: (e) => setProgress(Math.round((e.loaded / (e.total || 1)) * 100)) });
            return data;
        } catch (e) {
            setError(e.response?.data?.errors?.file?.[0] ?? e.response?.data?.message ?? 'Upload failed.');
            return null;
        } finally { setProgress(null); }
    };
    return { upload, progress, error };
}

/* ---------- About ---------- */
function About({ c, set, readOnly, moduleId, storageUrl, colors, errors }) {
    const { upload, progress, error } = useUpload(moduleId);
    const input = (k, props = {}) => <input className="input" disabled={readOnly} value={c[k] ?? ''} onChange={(e) => set({ [k]: props.type === 'number' ? Number(e.target.value) : e.target.value })} {...props} />;
    const area = (k, rows = 3, ph = '') => <textarea className="input" rows={rows} disabled={readOnly} placeholder={ph} value={c[k] ?? ''} onChange={(e) => set({ [k]: e.target.value })} />;
    return (
        <div className="grid gap-4 md:grid-cols-2">
            <Field label="Title" error={errors['content.title']}>{input('title', { maxLength: 80 })}</Field>
            <div className="grid grid-cols-3 gap-2">
                <Field label="Emoji">{input('emoji', { maxLength: 8 })}</Field>
                <Field label="Colour"><select className="input" disabled={readOnly} value={c.color} onChange={(e) => set({ color: e.target.value })}>{colors.map((k) => <option key={k}>{k}</option>)}</select></Field>
                <Field label="Bonus Points">{input('bonus_points', { type: 'number', min: 0 })}</Field>
            </div>
            <Field label="Summary" hint="One or two sentences children and parents see on the module card.">{area('summary', 2)}</Field>
            <div className="grid grid-cols-3 gap-2">
                <Field label="Age from">{input('age_min', { type: 'number', min: 5, max: 13 })}</Field>
                <Field label="Age to" error={errors['content.age_max']}>{input('age_max', { type: 'number', min: 5, max: 13 })}</Field>
                <Field label="Duration (weeks)">{input('duration_weeks', { type: 'number', min: 1, max: 8 })}</Field>
            </div>
            <Field label="Learning objectives (one per line)" hint="By the end, the child can…">
                <textarea className="input" rows="3" disabled={readOnly} value={(c.objectives ?? []).join('\n')} onChange={(e) => set({ objectives: e.target.value.split('\n') })} />
            </Field>
            <Field label="Thumbnail (1280×720 JPG or PNG, under 2 MB)" error={error}>
                <div className="flex items-center gap-3">
                    {c.thumbnail_path ? <img src={`${storageUrl}/${c.thumbnail_path}`} alt="" className="h-16 w-28 rounded-lg object-cover" /> : <div className="grid h-16 w-28 place-items-center rounded-lg bg-slate-100 text-3xl">{c.emoji}</div>}
                    {!readOnly && <input type="file" accept="image/png,image/jpeg,image/webp" className="text-sm" onChange={async (e) => { const f = e.target.files[0]; if (!f) return; const r = await upload(f, 'thumbnail'); if (r) set({ thumbnail_path: r.path }); e.target.value = ''; }} />}
                    {progress !== null && <span className="text-sm font-bold text-sky-600">{progress}%</span>}
                    {c.thumbnail_path && !readOnly && <button className="text-sm font-bold text-rose-500" onClick={() => set({ thumbnail_path: null })}>Remove</button>}
                </div>
            </Field>
            <Field label="🧒 Kid activity" hint="What the child does this month, in the class and the app.">{area('kid_activity', 3)}</Field>
            <Field label="👪 Parent activity" hint="How parents join in at home.">{area('parent_activity', 3)}</Field>
            <Field label="🧑‍🏫 Teacher activity" hint="What the teacher runs in the Week 1 class (the full guide goes in Week 1 as a teacher file).">{area('teacher_activity', 3)}</Field>
            <Field label="🏠 Home action (mission)" hint="One clear task a parent can confirm. Opens in Week 2." error={errors['content.mission']}>{area('mission', 3, 'e.g. Count the coins in your money box with a parent')}</Field>
        </div>
    );
}

/* ---------- Weeks ---------- */
function ItemForm({ initial, weeks, audiences, types, moduleId, onSave, onCancel }) {
    const [it, setIt] = useState(initial);
    const { upload, progress, error } = useUpload(moduleId);
    const set = (patch) => setIt((x) => ({ ...x, ...patch }));
    const needsMedia = ['video', 'image', 'pdf'].includes(it.type);
    return (
        <div className="grid gap-3 rounded-2xl border-2 border-dashed border-sky-200 bg-white p-4 md:grid-cols-2">
            <Field label="Title"><input className="input" value={it.title} onChange={(e) => set({ title: e.target.value })} /></Field>
            <div className="grid grid-cols-3 gap-2">
                <Field label="Week"><select className="input" value={it.week} onChange={(e) => set({ week: Number(e.target.value) })}>{Object.keys(weeks).map((w) => <option key={w} value={w}>Week {w}</option>)}</select></Field>
                <Field label="For"><select className="input" value={it.audience} onChange={(e) => set({ audience: e.target.value })}>{Object.entries(audiences).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
                <Field label="Type"><select className="input" value={it.type} onChange={(e) => set({ type: e.target.value })}>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></Field>
            </div>
            <div className="md:col-span-2"><Field label={it.type === 'story' ? 'Story text (40–80 words per slide)' : 'Text shown with the file'}><textarea className="input" rows="3" value={it.body ?? ''} onChange={(e) => set({ body: e.target.value })} /></Field></div>
            {needsMedia && (
                <>
                    <Field label="Upload a file (video, image, PDF or audio; up to 200 MB)" error={error}>
                        <input type="file" className="input" onChange={async (e) => { const f = e.target.files[0]; if (!f) return; const r = await upload(f); if (r) set({ media_path: r.path, media_url: null, _name: r.name }); }} />
                        {progress !== null && <div className="mt-1 h-2 overflow-hidden rounded bg-slate-100"><div className="h-full bg-sky-500" style={{ width: `${progress}%` }} /></div>}
                        {it.media_path && <p className="mt-1 text-xs font-bold text-emerald-700">✓ {it._name ?? it.media_path.split('/').pop()}</p>}
                    </Field>
                    <Field label="…or a link (YouTube Unlisted or another video URL)"><input className="input" placeholder="https://youtube.com/watch?v=…" value={it.media_url ?? ''} onChange={(e) => set({ media_url: e.target.value, media_path: e.target.value ? null : it.media_path })} /></Field>
                </>
            )}
            <div className="flex gap-2 md:col-span-2">
                <button type="button" className="btn-sky btn-sm" disabled={!it.title.trim() || progress !== null} onClick={() => onSave(it)}>{initial._new ? 'Add' : 'Done'}</button>
                <button type="button" className="btn-ghost btn-sm" onClick={onCancel}>Cancel</button>
            </div>
        </div>
    );
}

function Weeks({ c, set, readOnly, weeks, audiences, types, moduleId, storageUrl }) {
    const [editing, setEditing] = useState(null);   // {index} or {new, week, audience}
    const lessons = c.lessons ?? [];
    const update = (list) => set({ lessons: list });
    const move = (i, d) => { const j = i + d; if (j < 0 || j >= lessons.length) return; const l = [...lessons]; [l[i], l[j]] = [l[j], l[i]]; update(l); };
    return (
        <div className="space-y-5">
            {Object.entries(weeks).map(([w, meta]) => {
                const week = Number(w);
                const items = lessons.map((l, i) => [l, i]).filter(([l]) => l.week === week);
                return (
                    <section key={w} className="rounded-2xl bg-slate-50 p-4">
                        <div className="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <div className="text-xs font-extrabold uppercase text-slate-500">Week {w} · {meta.mode} · {meta.duration}</div>
                                <h3 className="font-display text-xl font-extrabold">{meta.emoji} {meta.title}</h3>
                                <p className="text-sm text-slate-500">{meta.description}</p>
                            </div>
                            {week === 2 && <span className="chip bg-white text-slate-600">🏠 Home mission opens this week</span>}
                            {week === 4 && <span className="chip bg-white text-slate-600">🎮 Game and quiz open this week</span>}
                        </div>
                        <input className="input mt-3" disabled={readOnly} placeholder="Plan for this week (shown to teachers and parents)" value={c.week_notes?.[w] ?? ''} onChange={(e) => set({ week_notes: { ...(c.week_notes ?? {}), [w]: e.target.value } })} />
                        <ul className="mt-3 space-y-2">
                            {items.map(([l, i]) => (
                                <li key={i}>
                                    {editing?.index === i ? (
                                        <ItemForm initial={l} weeks={weeks} audiences={audiences} types={types} moduleId={moduleId} onCancel={() => setEditing(null)}
                                            onSave={(it) => { const { _name, ...clean } = it; update(lessons.map((x, k) => (k === i ? clean : x))); setEditing(null); }} />
                                    ) : (
                                        <div className="flex flex-wrap items-center gap-2 rounded-xl bg-white px-3 py-2">
                                            <span className="chip bg-sky-50 text-sky-700">{AUD_EMOJI[l.audience]} {audiences[l.audience]}</span>
                                            <b className="flex-1">{l.title}</b>
                                            <span className="chip bg-slate-100">{types[l.type]}</span>
                                            {mediaUrl(l, storageUrl) && <a href={mediaUrl(l, storageUrl)} target="_blank" rel="noreferrer" className="text-sm font-bold text-sky-600">file ↗</a>}
                                            {!readOnly && (
                                                <span className="flex gap-2 text-sm font-bold">
                                                    <button onClick={() => move(i, -1)} title="Move up">↑</button>
                                                    <button onClick={() => move(i, 1)} title="Move down">↓</button>
                                                    <button className="text-sky-600" onClick={() => setEditing({ index: i })}>Edit</button>
                                                    <button className="text-rose-500" onClick={() => update(lessons.filter((_, k) => k !== i))}>Remove</button>
                                                </span>
                                            )}
                                        </div>
                                    )}
                                </li>
                            ))}
                        </ul>
                        {!readOnly && (editing?.new && editing.week === week ? (
                            <div className="mt-2"><ItemForm initial={{ _new: true, week, audience: editing.audience, type: editing.audience === 'kid' && week === 2 ? 'story' : 'pdf', title: '', body: '', media_path: null, media_url: '' }}
                                weeks={weeks} audiences={audiences} types={types} moduleId={moduleId} onCancel={() => setEditing(null)}
                                onSave={(it) => { const { _new, _name, ...clean } = it; update([...lessons, clean]); setEditing(null); }} /></div>
                        ) : (
                            <div className="mt-2 flex flex-wrap gap-2">
                                {Object.entries(audiences).map(([k, v]) => <button key={k} className="btn-ghost btn-sm" onClick={() => setEditing({ new: true, week, audience: k })}>+ {AUD_EMOJI[k]} {v}</button>)}
                            </div>
                        ))}
                    </section>
                );
            })}
        </div>
    );
}

/* ---------- Quiz ---------- */
function Quiz({ c, set, readOnly, errors }) {
    const qs = c.questions ?? [];
    const [importMsg, setImportMsg] = useState(null);
    const fileRef = useRef();
    const setQ = (i, patch) => set({ questions: qs.map((q, k) => (k === i ? { ...q, ...patch } : q)) });
    const onFile = async (e) => {
        const f = e.target.files[0]; e.target.value = '';
        if (!f) return;
        try {
            const { questions, errors: errs } = quizFromRows(await readTable(f));
            if (errs.length) { setImportMsg({ ok: false, lines: errs }); return; }
            if (qs.length && !window.confirm(`Replace the ${qs.length} current questions with ${questions.length} from the file?`)) return;
            set({ questions }); setImportMsg({ ok: true, lines: [`Imported ${questions.length} questions from ${f.name}. Save the draft to keep them.`] });
        } catch (err) { setImportMsg({ ok: false, lines: [err.message] }); }
    };
    const template = () => downloadCsv('module-quiz-template.csv', [QUIZ_HEADER, ...(qs.length ? qs.map((q) => [q.question, ...[0, 1, 2, 3].map((k) => q.options[k] ?? ''), 'ABCD'[q.correct_index], q.explanation ?? '']) : [['What is RM1 worth?', '100 sen', '10 sen', '50 sen', '', 'A', 'RM1 is 100 sen.']])]);
    return (
        <div>
            <div className="mb-4 flex flex-wrap items-center gap-2">
                <p className="flex-1 text-sm text-slate-500">3–5 questions, 2–4 options each, one correct answer and a one-line explanation. Children need two-thirds right to pass.</p>
                <button className="btn-ghost btn-sm" onClick={template}>⬇ {qs.length ? 'Download as spreadsheet' : 'Download template'}</button>
                {!readOnly && <><button className="btn-sky btn-sm" onClick={() => fileRef.current.click()}>⬆ Import .xlsx / .csv</button><input ref={fileRef} type="file" accept=".xlsx,.csv" hidden onChange={onFile} /></>}
            </div>
            {importMsg && <div className={`mb-4 rounded-xl p-3 text-sm font-semibold ${importMsg.ok ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-700'}`}>{importMsg.lines.map((l) => <div key={l}>{l}</div>)}</div>}
            {qs.map((q, i) => (
                <div key={i} className="mb-4 rounded-2xl bg-slate-50 p-4">
                    <div className="flex gap-2">
                        <span className="pt-2 font-bold text-slate-400">{i + 1}.</span>
                        <input className="input" disabled={readOnly} value={q.question} onChange={(e) => setQ(i, { question: e.target.value })} placeholder="Question" />
                        {!readOnly && <button className="text-sm font-bold text-rose-500" onClick={() => set({ questions: qs.filter((_, k) => k !== i) })}>Delete</button>}
                    </div>
                    <div className="mt-2 grid gap-2 sm:grid-cols-2">
                        {q.options.map((o, k) => (
                            <label key={k} className={`flex items-center gap-2 rounded-xl border-2 bg-white p-2 ${q.correct_index === k ? 'border-emerald-400' : 'border-transparent'}`}>
                                <input type="radio" disabled={readOnly} checked={q.correct_index === k} onChange={() => setQ(i, { correct_index: k })} title="Correct answer" />
                                <input className="w-full outline-none" disabled={readOnly} value={o} onChange={(e) => setQ(i, { options: q.options.map((x, j) => (j === k ? e.target.value : x)) })} />
                                {!readOnly && q.options.length > 2 && <button className="text-xs text-slate-400" onClick={() => setQ(i, { options: q.options.filter((_, j) => j !== k), correct_index: q.correct_index === k ? 0 : q.correct_index > k ? q.correct_index - 1 : q.correct_index })}>✕</button>}
                            </label>
                        ))}
                        {!readOnly && q.options.length < 4 && <button className="rounded-xl border-2 border-dashed p-2 text-sm font-bold text-slate-500" onClick={() => setQ(i, { options: [...q.options, ''] })}>+ option</button>}
                    </div>
                    <input className="input mt-2" disabled={readOnly} placeholder="Explanation shown after answering" value={q.explanation ?? ''} onChange={(e) => setQ(i, { explanation: e.target.value })} />
                    {Object.keys(errors).filter((k) => k.startsWith(`content.questions.${i}.`)).map((k) => <p key={k} className="mt-1 text-sm font-bold text-rose-500">{errors[k]}</p>)}
                </div>
            ))}
            {!readOnly && qs.length < 20 && <button className="btn-ghost btn-sm" onClick={() => set({ questions: [...qs, { question: '', options: ['', '', ''], correct_index: 0, explanation: '' }] })}>+ Add question</button>}
        </div>
    );
}

/* ---------- Game ---------- */
const isScalar = (v) => v === null || ['string', 'number', 'boolean'].includes(typeof v);
const isFlatRow = (o) => o && typeof o === 'object' && !Array.isArray(o) && Object.values(o).every((v) => isScalar(v) || (Array.isArray(v) && v.every(isScalar)));

function TableEditor({ name, rows, example, onChange, readOnly }) {
    const sample = example?.[0] ?? rows[0] ?? {};
    const cols = Array.from(new Set([...Object.keys(sample), ...rows.flatMap((r) => Object.keys(r))]));
    const [msg, setMsg] = useState(null);
    const fileRef = useRef();
    const show = (v) => (Array.isArray(v) ? v.join(' | ') : typeof v === 'boolean' ? (v ? 'yes' : 'no') : v ?? '');
    const setCell = (i, k, text) => onChange(rows.map((r, j) => (j === i ? { ...r, [k]: coerce(text, sample[k]) } : r)));
    const onFile = async (e) => {
        const f = e.target.files[0]; e.target.value = '';
        if (!f) return;
        try {
            const objs = rowsToObjects(await readTable(f));
            const missing = cols.filter((k) => !(k.toLowerCase() in (objs[0] ?? {})));
            if (!objs.length) { setMsg({ ok: false, text: 'No rows found under the heading row.' }); return; }
            if (missing.length) { setMsg({ ok: false, text: `Missing columns: ${missing.join(', ')}. Download the sheet to see the headings.` }); return; }
            onChange(objs.map((o) => Object.fromEntries(cols.map((k) => [k, coerce(o[k.toLowerCase()], sample[k])]))));
            setMsg({ ok: true, text: `Imported ${objs.length} rows into "${name}". Save the draft to keep them.` });
        } catch (err) { setMsg({ ok: false, text: err.message }); }
    };
    return (
        <div className="rounded-2xl bg-slate-50 p-3">
            <div className="mb-2 flex flex-wrap items-center gap-2">
                <b className="flex-1 capitalize">{name.replace(/_/g, ' ')} ({rows.length})</b>
                <button className="btn-ghost btn-sm" onClick={() => downloadCsv(`game-${name}.csv`, [cols, ...rows.map((r) => cols.map((k) => show(r[k])))])}>⬇ Sheet</button>
                {!readOnly && <><button className="btn-sky btn-sm" onClick={() => fileRef.current.click()}>⬆ Import</button><input ref={fileRef} type="file" accept=".xlsx,.csv" hidden onChange={onFile} /></>}
            </div>
            {msg && <p className={`mb-2 text-sm font-semibold ${msg.ok ? 'text-emerald-700' : 'text-rose-600'}`}>{msg.text}</p>}
            <div className="overflow-x-auto">
                <table className="w-full text-sm">
                    <thead><tr>{cols.map((k) => <th key={k} className="px-1 text-left text-xs uppercase text-slate-500">{k}</th>)}<th /></tr></thead>
                    <tbody>{rows.map((r, i) => (
                        <tr key={i}>{cols.map((k) => (
                            <td key={k} className="p-1"><input className="input min-w-[90px] py-1 text-sm" disabled={readOnly} value={show(r[k])} onChange={(e) => setCell(i, k, e.target.value)} /></td>
                        ))}<td>{!readOnly && <button className="px-2 text-rose-500" onClick={() => onChange(rows.filter((_, j) => j !== i))}>✕</button>}</td></tr>
                    ))}</tbody>
                </table>
            </div>
            {!readOnly && <button className="mt-2 text-sm font-bold text-sky-600" onClick={() => onChange([...rows, Object.fromEntries(cols.map((k) => [k, Array.isArray(sample[k]) ? [] : typeof sample[k] === 'number' ? 0 : typeof sample[k] === 'boolean' ? false : '']))])}>+ Row</button>}
            {cols.some((k) => Array.isArray(sample[k])) && <p className="mt-1 text-xs text-slate-500">For lists inside a cell, separate items with | (for example: Aina | Ben | Same).</p>}
        </div>
    );
}

function Game({ c, set, readOnly, games }) {
    const cfg = c.game_config ?? {};
    const example = games[c.game_key]?.config ?? {};
    const [raw, setRaw] = useState(false);
    const [json, setJson] = useState('');
    const [jsonError, setJsonError] = useState(null);
    useEffect(() => { setJson(JSON.stringify(cfg, null, 2)); }, [raw]);   // eslint-disable-line react-hooks/exhaustive-deps
    const put = (k, v) => set({ game_config: { ...cfg, [k]: v } });

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap items-end gap-3">
                <Field label="Game engine">
                    <select className="input" disabled={readOnly} value={c.game_key} onChange={(e) => {
                        if (window.confirm('Switch game engine? Its settings will be replaced with that engine\'s sample content.')) set({ game_key: e.target.value, game_config: games[e.target.value]?.config ?? {} });
                    }}>{Object.entries(games).map(([k, g]) => <option key={k} value={k}>{k} (as in {g.example})</option>)}</select>
                </Field>
                <button className="btn-ghost btn-sm" onClick={() => setRaw(!raw)}>{raw ? 'Back to the form' : 'Edit as JSON'}</button>
                {!readOnly && <button className="btn-ghost btn-sm" onClick={() => window.confirm('Replace the settings with the engine\'s sample content?') && set({ game_config: example })}>Reset to sample</button>}
            </div>
            <p className="text-sm text-slate-500">Every game scores out of 100; 50 or more unlocks the quiz. Use emojis for pictures; no image files are needed.</p>
            {raw ? (
                <div>
                    <textarea className="input font-mono text-sm" rows="18" disabled={readOnly} value={json} onChange={(e) => {
                        setJson(e.target.value);
                        try { const v = JSON.parse(e.target.value); if (typeof v !== 'object' || Array.isArray(v)) throw new Error('The settings must be one { … } object.'); setJsonError(null); set({ game_config: v }); } catch (err) { setJsonError(err.message); }
                    }} />
                    {jsonError && <p className="text-sm font-bold text-rose-500">{jsonError}</p>}
                </div>
            ) : Object.entries(cfg).map(([k, v]) => {
                if (isScalar(v)) {
                    return <Field key={k} label={k.replace(/_/g, ' ')}><input className="input max-w-xs" disabled={readOnly} type={typeof v === 'number' ? 'number' : 'text'} value={v ?? ''} onChange={(e) => put(k, coerce(e.target.value, example[k] ?? v))} /></Field>;
                }
                if (Array.isArray(v) && v.every(isFlatRow)) {
                    return <TableEditor key={`${c.game_key}-${k}`} name={k} rows={v} example={Array.isArray(example[k]) ? example[k] : null} readOnly={readOnly} onChange={(rows) => put(k, rows)} />;
                }
                if (isFlatRow(v)) {
                    return (
                        <div key={k} className="rounded-2xl bg-slate-50 p-3">
                            <b className="capitalize">{k.replace(/_/g, ' ')}</b>
                            <div className="mt-2 grid gap-2 sm:grid-cols-3">{Object.entries(v).map(([kk, vv]) => (
                                <Field key={kk} label={kk}><input className="input" disabled={readOnly} value={Array.isArray(vv) ? vv.join(' | ') : vv ?? ''} onChange={(e) => put(k, { ...v, [kk]: coerce(e.target.value, example[k]?.[kk] ?? vv) })} /></Field>
                            ))}</div>
                        </div>
                    );
                }
                return (
                    <div key={k} className="rounded-2xl bg-slate-50 p-3">
                        <b className="capitalize">{k.replace(/_/g, ' ')}</b> <span className="text-xs text-slate-500">(nested settings: edit with "Edit as JSON")</span>
                        <pre className="mt-2 max-h-48 overflow-auto rounded-lg bg-white p-2 text-xs">{JSON.stringify(v, null, 2)}</pre>
                    </div>
                );
            })}
        </div>
    );
}

/* ---------- Preview ---------- */
function Preview({ c, weeks, storageUrl }) {
    const [who, setWho] = useState('kid');
    const [week, setWeek] = useState(2);
    const items = (c.lessons ?? []).filter((l) => l.audience === who && l.week === week);
    return (
        <div>
            <div className="mb-4 flex flex-wrap gap-2">
                {[['kid', '🧒 Child'], ['parent', '👪 Parent'], ['teacher', '🧑‍🏫 Teacher']].map(([k, l]) => <button key={k} className={who === k ? 'btn-primary btn-sm' : 'btn-ghost btn-sm'} onClick={() => setWho(k)}>{l}</button>)}
                <span className="mx-2 border-l" />
                {Object.entries(weeks).map(([w, m]) => <button key={w} className={week === Number(w) ? 'btn-sky btn-sm' : 'btn-ghost btn-sm'} onClick={() => setWeek(Number(w))}>W{w} {m.emoji}</button>)}
            </div>
            <div className="rounded-3xl bg-gradient-to-br from-sky-50 to-amber-50 p-5">
                <div className="text-xs font-extrabold uppercase text-slate-500">Week {week}: {weeks[week].title} · {weeks[week].mode}</div>
                <h3 className="font-display text-2xl font-extrabold">{c.emoji} {c.title}</h3>
                {c.week_notes?.[week] && who !== 'kid' && <p className="mt-1 text-slate-700">{c.week_notes[week]}</p>}
                {who === 'teacher' && week === 1 && c.teacher_activity && <p className="mt-2 rounded-xl bg-white p-3 text-sm"><b>Teacher activity:</b> {c.teacher_activity}</p>}
                {who === 'parent' && c.parent_activity && <p className="mt-2 rounded-xl bg-white p-3 text-sm"><b>Parent activity:</b> {c.parent_activity}</p>}
                {who === 'kid' && week === 1 && <p className="mt-2 rounded-xl bg-white p-3 text-sm font-bold text-sky-800">🏫 This week: your class at the centre. {c.kid_activity}</p>}
                {who === 'kid' && week === 3 && <p className="mt-2 rounded-xl bg-white p-3 text-sm font-bold text-violet-800">💬 This week: the live online class.</p>}
                <div className="mt-3 space-y-3">
                    {items.length === 0 && <p className="text-sm text-slate-500">Nothing for {who === 'kid' ? 'children' : who === 'parent' ? 'parents' : 'teachers'} in this week.</p>}
                    {items.map((l, i) => {
                        const url = mediaUrl(l, storageUrl);
                        const embed = embedOf(url);
                        return (
                            <div key={i} className="rounded-2xl bg-white p-4 shadow-soft">
                                <div className="font-display text-lg font-extrabold">{l.title}</div>
                                {l.body && <p className="mt-1 whitespace-pre-line text-slate-700">{l.body}</p>}
                                {l.type === 'video' && url && (embed ? <iframe className="mt-3 aspect-video w-full rounded-2xl" src={embed} allowFullScreen title={l.title} /> : <video className="mt-3 w-full rounded-2xl" src={url} controls />)}
                                {l.type === 'image' && url && <img className="mt-3 max-h-80 rounded-2xl" src={url} alt={l.title} />}
                                {l.type === 'pdf' && url && <a className="btn-ghost btn-sm mt-3 inline-block" href={url} target="_blank" rel="noreferrer">📄 Open PDF</a>}
                            </div>
                        );
                    })}
                    {who === 'kid' && week === 2 && c.mission && <div className="rounded-2xl bg-emerald-50 p-4"><b>🏠 Home mission:</b> {c.mission}</div>}
                    {who === 'kid' && week === 4 && <div className="rounded-2xl bg-white p-4"><b>🎮 Game:</b> {c.game_key} · <b>🧠 Quiz:</b> {(c.questions ?? []).length} questions · <b>🪙 {c.bonus_points} BP</b></div>}
                </div>
            </div>
        </div>
    );
}

/* ---------- Versions ---------- */
function Versions({ versions, module, draftOpen, completions }) {
    return (
        <div>
            <p className="mb-3 text-sm text-slate-500">Every published version is kept. Publishing never deletes children's progress: {completions} {completions === 1 ? 'child has' : 'children have'} completed this module so far. Restoring copies an earlier version into a new draft.</p>
            <ul className="space-y-2">{versions.map((v) => (
                <li key={v.id} className="flex flex-wrap items-center gap-3 rounded-xl bg-slate-50 p-3">
                    <b>v{v.number}</b>
                    <span className={`chip ${VSTATUS[v.status]}`}>{v.status_label}</span>
                    <span className="flex-1 text-sm">
                        {v.title} · {v.lessons} items · {v.questions} questions
                        <span className="block text-xs text-slate-500">
                            {[v.author && `by ${v.author}`, v.submitted_at && `sent ${day(v.submitted_at)}${v.submitter ? ` by ${v.submitter}` : ''}`, v.published_at && `published ${day(v.published_at)}${v.reviewer ? ` by ${v.reviewer}` : ''}`, v.change_note].filter(Boolean).join(' · ')}
                        </span>
                        {v.review_comment && <span className="block text-xs font-bold text-amber-700">HQ comment: {v.review_comment}</span>}
                    </span>
                    {['published', 'superseded'].includes(v.status) && !draftOpen && (
                        <button className="btn-ghost btn-sm" onClick={() => router.post(route('admin.modules.draft', module.id), { from: v.id }, { preserveScroll: true })}>Restore as draft</button>
                    )}
                </li>
            ))}</ul>
        </div>
    );
}

/* ---------- Page ---------- */
export default function ModuleBuilder({ module, draft, versions, completions, games, tiers, weeks, audiences, types, colors, takenSequences, storageUrl, isAdmin, errors = {} }) {
    const [tab, setTab] = useState('about');
    const [c, setC] = useState(draft?.content ?? module.published);
    const [dirty, setDirty] = useState(false);
    const [dialog, setDialog] = useState(null);   // submit | publish | return
    const [note, setNote] = useState('');
    const [placement, setPlacement] = useState({ tier: module.tier, sequence: module.sequence ?? '' });
    useEffect(() => { setC(draft?.content ?? module.published); setDirty(false); }, [draft?.id, draft?.updated_at, draft?.status]);   // eslint-disable-line react-hooks/exhaustive-deps
    useEffect(() => {
        const warn = (e) => { if (dirty) { e.preventDefault(); e.returnValue = ''; } };
        window.addEventListener('beforeunload', warn);
        return () => window.removeEventListener('beforeunload', warn);
    }, [dirty]);

    const readOnly = !draft || draft.status !== 'draft';
    const set = (patch) => { setC((x) => ({ ...x, ...patch })); setDirty(true); };
    const save = (then) => router.put(route('admin.modules.save', [module.id, draft.id]), { content: c }, { preserveScroll: true, onSuccess: () => { setDirty(false); then?.(); } });
    const act = (name, data = {}) => router.post(route(`admin.modules.${name}`, [module.id, draft.id]), data, { preserveScroll: true, onSuccess: () => { setDialog(null); setNote(''); } });
    const errList = useMemo(() => Object.entries(errors).filter(([k]) => k.startsWith('content')).flatMap(([, v]) => (Array.isArray(v) ? v : [v])), [errors]);
    const tier = tiers[module.tier];

    return (
        <AdminLayout title={`Module builder: ${c?.title ?? ''}`}>
            <Link href={route('admin.modules')} className="font-bold text-sky-600">← All modules</Link>

            <div className="card mt-3 flex flex-wrap items-center gap-4">
                <div className="grid h-16 w-16 place-items-center rounded-2xl bg-slate-100 text-4xl">{c?.emoji}</div>
                <div className="min-w-0 flex-1">
                    <div className="label">{tier?.emoji} {tier?.name} · {module.sequence ? `Month ${module.sequence}` : 'Not on the journey'} · #{module.number}</div>
                    <h1 className="truncate text-2xl font-extrabold">{c?.title}</h1>
                    <div className="mt-1 flex flex-wrap gap-2 text-sm">
                        <span className={`chip ${module.status === 'published' ? 'bg-emerald-100 text-emerald-700' : module.status === 'archived' ? 'bg-slate-200 text-slate-600' : 'bg-slate-100 text-slate-600'}`}>
                            {module.status === 'published' ? '🟢 Live for children' : module.status === 'archived' ? 'Archived' : 'Never published'}
                        </span>
                        {draft && <span className={`chip ${VSTATUS[draft.status]}`}>Editing v{draft.number}: {draft.status_label}</span>}
                        {dirty && <span className="chip bg-amber-100 text-amber-800">Unsaved changes</span>}
                    </div>
                </div>
                <div className="flex flex-wrap gap-2">
                    {!draft && module.status !== 'archived' && <button className="btn-primary" onClick={() => router.post(route('admin.modules.draft', module.id), {}, { preserveScroll: true })}>✏️ Edit (start a draft)</button>}
                    {draft?.status === 'draft' && <>
                        <button className="btn-sky" disabled={!dirty} onClick={() => save()}>💾 Save draft</button>
                        <button className="btn-ghost" onClick={() => (dirty ? save(() => setDialog('submit')) : setDialog('submit'))}>Send for review</button>
                        {isAdmin && <button className="btn-primary" onClick={() => (dirty ? save(() => setDialog('publish')) : setDialog('publish'))}>Publish</button>}
                    </>}
                    {draft?.status === 'review' && isAdmin && <>
                        <button className="btn-primary" onClick={() => setDialog('publish')}>Approve & publish</button>
                        <button className="btn-ghost" onClick={() => setDialog('return')}>Return with comment</button>
                    </>}
                    {draft && <button className="btn-ghost text-rose-600" onClick={() => window.confirm('Discard this draft? The live module stays as it is.') && router.delete(route('admin.modules.discard', [module.id, draft.id]), { preserveScroll: true })}>Discard</button>}
                </div>
            </div>

            {draft?.status === 'review' && <p className="mt-3 rounded-2xl bg-amber-50 p-3 text-sm font-semibold text-amber-800">⏳ Waiting for HQ review{draft.submitter ? ` (sent by ${draft.submitter})` : ''}. {isAdmin ? 'Check the Preview tab, then publish it or return it with a comment.' : 'Editing is locked until HQ publishes or returns it.'}</p>}
            {draft?.review_comment && draft.status === 'draft' && <p className="mt-3 rounded-2xl bg-amber-50 p-3 text-sm font-semibold text-amber-800">💬 HQ asked for changes: {draft.review_comment}</p>}
            {!draft && <p className="mt-3 rounded-2xl bg-sky-50 p-3 text-sm text-sky-800">You're looking at the live version. Editing starts a draft; children keep seeing the live version until a new one is published.</p>}
            {errList.length > 0 && <div className="mt-3 rounded-2xl bg-rose-50 p-3 text-sm font-semibold text-rose-700">{errList.map((e) => <div key={e}>• {e}</div>)}</div>}

            <div className="mt-4 grid gap-4 xl:grid-cols-4">
                <div className="xl:col-span-3">
                    <div className="mb-3 flex flex-wrap gap-1">
                        {TABS.map(([k, l]) => <button key={k} onClick={() => setTab(k)} className={`rounded-xl px-3 py-2 text-sm font-bold ${tab === k ? 'bg-slate-800 text-white' : 'bg-white text-slate-600'}`}>{l}</button>)}
                    </div>
                    <div className="card">
                        {!c ? <p className="text-slate-500">This module has no content yet.</p> : <>
                            {tab === 'about' && <About c={c} set={set} readOnly={readOnly} moduleId={module.id} storageUrl={storageUrl} colors={colors} errors={errors} />}
                            {tab === 'weeks' && <Weeks c={c} set={set} readOnly={readOnly} weeks={weeks} audiences={audiences} types={types} moduleId={module.id} storageUrl={storageUrl} />}
                            {tab === 'quiz' && <Quiz c={c} set={set} readOnly={readOnly} errors={errors} />}
                            {tab === 'game' && <Game c={c} set={set} readOnly={readOnly} games={games} />}
                            {tab === 'preview' && <Preview c={c} weeks={weeks} storageUrl={storageUrl} />}
                        </>}
                        {tab === 'versions' && <Versions versions={versions} module={module} draftOpen={!!draft} completions={completions} />}
                    </div>
                </div>

                <aside className="space-y-4">
                    {draft && (
                        <div className="card">
                            <h2 className="mb-2 font-extrabold">Ready to publish?</h2>
                            {draft.problems.length === 0 ? <p className="text-sm font-bold text-emerald-700">✓ Everything on the checklist is done.</p> : (
                                <ul className="space-y-1 text-sm">{draft.problems.map((p) => <li key={p} className="text-rose-700">○ {p}</li>)}</ul>
                            )}
                            <p className="mt-2 text-xs text-slate-500">Checked when the draft is saved.</p>
                        </div>
                    )}
                    {isAdmin && (
                        <div className="card">
                            <h2 className="mb-2 font-extrabold">Journey placement</h2>
                            <p className="mb-2 text-xs text-slate-500">Changes the schedule straight away (not part of a version).</p>
                            <select className="input mb-2" value={placement.tier} onChange={(e) => setPlacement({ tier: e.target.value, sequence: '' })}>{Object.entries(tiers).map(([k, t]) => <option key={k} value={k}>{t.name}</option>)}</select>
                            <select className="input" value={placement.sequence} onChange={(e) => setPlacement({ ...placement, sequence: e.target.value })}>
                                <option value="">Not on the journey</option>
                                {Array.from({ length: 12 }, (_, i) => i + 1).map((n) => <option key={n} value={n} disabled={placement.tier === module.tier && !!takenSequences[n]}>Month {n}{placement.tier === module.tier && takenSequences[n] ? ` (${takenSequences[n]})` : ''}</option>)}
                            </select>
                            {errors.sequence && <p className="mt-1 text-sm font-bold text-rose-500">{errors.sequence}</p>}
                            <button className="btn-ghost btn-sm mt-2" onClick={() => router.put(route('admin.modules.placement', module.id), { tier: placement.tier, sequence: placement.sequence || null }, { preserveScroll: true })}>Save placement</button>
                            <hr className="my-3" />
                            <button className="text-sm font-bold text-slate-600" onClick={() => window.confirm(module.status === 'archived' ? 'Restore this module?' : 'Archive this module? It leaves every journey; children\'s progress and points are kept.') && router.put(route('admin.modules.archive', module.id), { archived: module.status !== 'archived' }, { preserveScroll: true })}>
                                {module.status === 'archived' ? '↩ Restore module' : '🗄 Archive module'}
                            </button>
                        </div>
                    )}
                </aside>
            </div>

            <Modal open={!!dialog} onClose={() => setDialog(null)} title={{ submit: 'Send for review', publish: `Publish version ${draft?.number}`, return: 'Return to the author' }[dialog] ?? ''}>
                <div className="space-y-3">
                    {dialog === 'publish' && <p className="text-sm text-slate-600">Children, parents and teachers will see this version straight away. The current live version is kept in the history. Children's progress is not affected.</p>}
                    {dialog === 'submit' && <p className="text-sm text-slate-600">HQ will review it. You can't edit it while it's in review.</p>}
                    <textarea className="input" rows="3" placeholder={dialog === 'return' ? 'What needs to change? (required)' : 'What changed in this version? (optional)'} value={note} onChange={(e) => setNote(e.target.value)} />
                    {errList.length > 0 && <div className="text-sm font-semibold text-rose-700">{errList.map((e) => <div key={e}>• {e}</div>)}</div>}
                    <button className="btn-primary w-full" disabled={dialog === 'return' && !note.trim()} onClick={() => act(dialog, dialog === 'return' ? { comment: note } : { note })}>
                        {{ submit: 'Send for review', publish: 'Publish now', return: 'Return with comment' }[dialog]}
                    </button>
                </div>
            </Modal>
        </AdminLayout>
    );
}
