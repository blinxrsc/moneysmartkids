import { Link, router, useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';

export default function ModuleEdit({ module, tiers, weeks, audiences, takenSequences }) {
    const form = useForm({
        title: module.title, emoji: module.emoji, summary: module.summary, objectives: module.objectives, mission: module.mission,
        bonus_points: module.bonus_points, age_min: module.age_min, age_max: module.age_max, tier: module.tier, is_published: module.is_published,
        game_config: JSON.stringify(module.game_config ?? {}, null, 2),
        sequence: module.sequence ?? '', week_notes: { 1: '', 2: '', 3: '', 4: '', ...(module.week_notes ?? {}) },
    });
    const lesson = useForm({ title: '', type: 'video', body: '', media_url: '', file: null, week: 2, audience: 'kid' });
    const quiz = useForm({ questions: module.questions.map(({ question, options, correct_index, explanation }) => ({ question, options, correct_index, explanation: explanation || '' })) });
    const setQ = (i, key, val) => quiz.setData('questions', quiz.data.questions.map((q, k) => (k === i ? { ...q, [key]: val } : q)));
    const err = (f, k) => f.errors[k] && <p className="mt-1 text-sm font-bold text-rose-500">{f.errors[k]}</p>;

    return (
        <AdminLayout title={`Module ${module.number}: ${module.title}`}>
            <Link href={route('admin.modules')} className="font-bold text-sky-600">← All modules</Link>

            <form className="card mt-4 grid gap-4 md:grid-cols-2" onSubmit={(e) => { e.preventDefault(); form.put(route('admin.modules.update', module.id), { preserveScroll: true }); }}>
                <div><label className="label">Title</label><input className="input" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />{err(form, 'title')}</div>
                <div className="grid grid-cols-3 gap-2">
                    <div><label className="label">Emoji</label><input className="input" value={form.data.emoji} onChange={(e) => form.setData('emoji', e.target.value)} /></div>
                    <div><label className="label">Bonus Points</label><input type="number" className="input" value={form.data.bonus_points} onChange={(e) => form.setData('bonus_points', e.target.value)} /></div>
                    <div><label className="label">Tier</label><select className="input" value={form.data.tier} onChange={(e) => form.setData('tier', e.target.value)}>{Object.entries(tiers).map(([k, t]) => <option key={k} value={k}>{t.name}</option>)}</select></div>
                </div>
                <div className="md:col-span-2"><label className="label">Summary</label><textarea className="input" rows="2" value={form.data.summary} onChange={(e) => form.setData('summary', e.target.value)} /></div>
                <div className="md:col-span-2"><label className="label">Learning objectives (one per line)</label>
                    <textarea className="input" rows="3" value={form.data.objectives.join('\n')} onChange={(e) => form.setData('objectives', e.target.value.split('\n').filter((x) => x.trim() !== ''))} /></div>
                <div className="md:col-span-2"><label className="label">Real-life mission</label><input className="input" value={form.data.mission} onChange={(e) => form.setData('mission', e.target.value)} /></div>
                <div className="grid grid-cols-2 gap-2">
                    <div><label className="label">Age from</label><input type="number" className="input" value={form.data.age_min} onChange={(e) => form.setData('age_min', e.target.value)} /></div>
                    <div><label className="label">Age to</label><input type="number" className="input" value={form.data.age_max} onChange={(e) => form.setData('age_max', e.target.value)} />{err(form, 'age_max')}</div>
                </div>
                <div>
                    <label className="label">Month on the journey</label>
                    <select className="input" value={form.data.sequence} onChange={(e) => form.setData('sequence', e.target.value)}>
                        <option value="">Not on the journey</option>
                        {Array.from({ length: 12 }, (_, i) => i + 1).map((n) => <option key={n} value={n} disabled={form.data.tier === module.tier && takenSequences[n]}>Month {n}{form.data.tier === module.tier && takenSequences[n] ? ` (${takenSequences[n]})` : ''}</option>)}
                    </select>
                    {err(form, 'sequence')}
                </div>
                <div className="md:col-span-2">
                    <label className="label">The four weeks (shown to teachers and parents)</label>
                    <div className="grid gap-2 md:grid-cols-2">
                        {Object.entries(weeks).map(([w, meta]) => (
                            <div key={w}><div className="text-xs font-bold text-slate-500">Week {w} · {meta.emoji} {meta.title} ({meta.mode})</div>
                                <input className="input" placeholder={meta.description} value={form.data.week_notes[w] ?? ''} onChange={(e) => form.setData('week_notes', { ...form.data.week_notes, [w]: e.target.value })} /></div>
                        ))}
                    </div>
                </div>
                <label className="flex items-center gap-3 font-bold"><input type="checkbox" className="h-5 w-5 accent-emerald-500" checked={form.data.is_published} onChange={(e) => form.setData('is_published', e.target.checked)} /> Published (visible to kids)</label>
                <details className="md:col-span-2">
                    <summary className="cursor-pointer font-bold text-slate-600">Advanced: game settings ({module.game_key})</summary>
                    <textarea className="input mt-2 font-mono text-sm" rows="10" value={form.data.game_config} onChange={(e) => form.setData('game_config', e.target.value)} />
                    {err(form, 'game_config')}
                </details>
                <div className="md:col-span-2"><button className="btn-primary" disabled={form.processing}>Save module</button></div>
            </form>

            <section className="card mt-6">
                <h2 className="mb-1 text-2xl font-extrabold">📖 Lessons & uploaded content</h2>
                <p className="mb-3 text-sm text-slate-500">Children see their content when its week opens. Teacher materials appear for the cohort's teachers before the module starts; parent tips appear on the child's page.</p>
                <ol className="mb-4 space-y-2">
                    {module.lessons.map((l) => (
                        <li key={l.id} className="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2">
                            <span><span className="chip mr-2 bg-sky-100 text-sky-700">W{l.week}</span><b>{l.title}</b> <span className="chip ml-2 bg-white">{l.type}</span><span className="chip ml-1 bg-white">{audiences[l.audience]}</span>{l.media && <a className="ml-2 text-sm text-sky-600" href={l.media} target="_blank" rel="noreferrer">view file</a>}</span>
                            <button className="text-sm font-bold text-rose-500" onClick={() => router.delete(route('admin.lessons.destroy', l.id), { preserveScroll: true })}>Remove</button>
                        </li>
                    ))}
                </ol>
                <form className="grid gap-3 rounded-2xl border-2 border-dashed border-sky-200 p-4 md:grid-cols-2" onSubmit={(e) => { e.preventDefault(); lesson.post(route('admin.lessons.store', module.id), { forceFormData: true, preserveScroll: true, onSuccess: () => lesson.reset() }); }}>
                    <div><label className="label">Title</label><input className="input" value={lesson.data.title} onChange={(e) => lesson.setData('title', e.target.value)} />{err(lesson, 'title')}</div>
                    <div className="grid grid-cols-2 gap-2">
                        <div><label className="label">Week</label><select className="input" value={lesson.data.week} onChange={(e) => lesson.setData('week', Number(e.target.value))}>{Object.entries(weeks).map(([w, m]) => <option key={w} value={w}>Week {w}: {m.title}</option>)}</select></div>
                        <div><label className="label">For</label><select className="input" value={lesson.data.audience} onChange={(e) => lesson.setData('audience', e.target.value)}>{Object.entries(audiences).map(([k, v]) => <option key={k} value={k}>{v}</option>)}</select></div>
                    </div>
                    <div><label className="label">Type</label><select className="input" value={lesson.data.type} onChange={(e) => lesson.setData('type', e.target.value)}><option value="video">Video</option><option value="image">Image</option><option value="pdf">PDF worksheet</option><option value="story">Story text</option></select></div>
                    <div className="md:col-span-2"><label className="label">Text (shown with the media)</label><textarea className="input" rows="2" value={lesson.data.body} onChange={(e) => lesson.setData('body', e.target.value)} /></div>
                    <div><label className="label">Upload file (video, image, PDF, up to 200 MB)</label><input type="file" className="input" onChange={(e) => lesson.setData('file', e.target.files[0])} />{err(lesson, 'file')}</div>
                    <div><label className="label">…or a YouTube / video link</label><input className="input" placeholder="https://youtube.com/watch?v=…" value={lesson.data.media_url} onChange={(e) => lesson.setData('media_url', e.target.value)} />{err(lesson, 'media_url')}</div>
                    {lesson.progress && <div className="md:col-span-2 font-bold text-sky-600">Uploading… {lesson.progress.percentage}%</div>}
                    <div className="md:col-span-2"><button className="btn-sky btn-sm" disabled={lesson.processing}>Add lesson</button></div>
                </form>
            </section>

            <section className="card mt-6">
                <h2 className="mb-3 text-2xl font-extrabold">🧠 Quiz</h2>
                {quiz.data.questions.map((q, i) => (
                    <div key={i} className="mb-4 rounded-2xl bg-slate-50 p-4">
                        <div className="flex gap-2"><input className="input" value={q.question} onChange={(e) => setQ(i, 'question', e.target.value)} placeholder="Question" />
                            <button type="button" className="text-sm font-bold text-rose-500" onClick={() => quiz.setData('questions', quiz.data.questions.filter((_, k) => k !== i))}>Delete</button></div>
                        <div className="mt-2 grid gap-2 sm:grid-cols-3">
                            {q.options.map((o, k) => (
                                <label key={k} className={`flex items-center gap-2 rounded-xl border-2 bg-white p-2 ${q.correct_index === k ? 'border-emerald-400' : 'border-transparent'}`}>
                                    <input type="radio" checked={q.correct_index === k} onChange={() => setQ(i, 'correct_index', k)} />
                                    <input className="w-full outline-none" value={o} onChange={(e) => setQ(i, 'options', q.options.map((x, j) => (j === k ? e.target.value : x)))} />
                                </label>
                            ))}
                        </div>
                        <input className="input mt-2" placeholder="Explanation shown after answering" value={q.explanation} onChange={(e) => setQ(i, 'explanation', e.target.value)} />
                    </div>
                ))}
                <div className="flex gap-2">
                    <button type="button" className="btn-ghost btn-sm" onClick={() => quiz.setData('questions', [...quiz.data.questions, { question: '', options: ['', '', ''], correct_index: 0, explanation: '' }])}>+ Add question</button>
                    <button type="button" className="btn-primary btn-sm" onClick={() => quiz.put(route('admin.quiz.update', module.id), { preserveScroll: true })}>Save quiz</button>
                </div>
                {Object.keys(quiz.errors).length > 0 && <p className="mt-2 font-bold text-rose-500">Please fill in every question and option.</p>}
            </section>
        </AdminLayout>
    );
}
