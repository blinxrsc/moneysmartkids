import { useEffect, useRef, useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import axios from 'axios';

/**
 * Plays an interactive story (URS FR-014). `driver.step(action, option)` returns
 * {state, feedback}: for a child it calls the server (which saves the place and scores),
 * in the builder preview it runs the same rules in the browser.
 */
export function serverDriver(moduleId, uid) {
    return { step: async (action, option = null) => (await axios.post(route('kid.module.story', [moduleId, uid]), { action, option })).data };
}

/** Same rules as App\Services\StoryService, for previews (needs the full story with answers). */
export function previewDriver(story) {
    let s = { scene_id: story.start, path: [story.start], answers: {}, score: null, best_score: null, completed: false, plays: 1 };
    const scene = (id) => story.scenes.find((x) => x.id === id);
    const state = () => {
        const a = s.answers[s.scene_id];
        return { ...s, answered: a ? { correct: a.correct, attempts: a.attempts, can_continue: a.correct || a.attempts >= 2 } : null, ended: scene(s.scene_id)?.kind === 'end' };
    };
    const moveTo = (id) => {
        const sc = scene(id);
        if (!sc) throw new Error('This scene goes nowhere yet.');
        s = { ...s, scene_id: id, path: [...s.path, id] };
        if (sc.kind === 'end') {
            const asked = Object.values(s.answers);
            const score = asked.length ? Math.round((100 * asked.filter((a) => a.first_try).length) / asked.length) : 100;
            s = { ...s, score, best_score: Math.max(score, s.best_score ?? 0), completed: true };
        }
    };
    return {
        initial: state,
        step: async (action, option = null) => {
            const sc = scene(s.scene_id);
            let feedback = null;
            if (action === 'restart') s = { ...s, scene_id: story.start, path: [story.start], answers: {}, score: null, plays: s.plays + 1 };
            if (action === 'answer') {
                const opt = sc.options[option];
                const a = s.answers[sc.id] ?? { attempts: 0, correct: false, first_try: false };
                if (!a.correct) { a.attempts++; a.correct = !!opt.correct; a.first_try = a.correct && a.attempts === 1; }
                s = { ...s, answers: { ...s.answers, [sc.id]: a } };
                feedback = { correct: !!opt.correct, text: opt.feedback || (opt.correct ? "That's right! 🎉" : 'Not quite. Try again!'), reveal: !a.correct && a.attempts >= 2 ? sc.options.map((o, i) => (o.correct ? i : null)).filter((i) => i !== null) : null };
            }
            if (action === 'choose') { const ch = sc.choices[option]; feedback = ch.feedback ? { text: ch.feedback } : null; moveTo(ch.next); }
            if (action === 'next') moveTo(sc.next);
            return { state: state(), feedback };
        },
    };
}

const OUTCOME = { good: ['🏆', 'from-emerald-300 to-amber-200'], okay: ['🙂', 'from-sky-200 to-emerald-200'], retry: ['🔁', 'from-rose-200 to-amber-200'] };

export default function StoryPlayer({ story, initialState, driver, onComplete, compact = false }) {
    const drv = useRef(driver).current;     // keep the driver this player started with
    const [st, setSt] = useState(() => initialState ?? drv.initial?.() ?? null);
    const [fb, setFb] = useState(null);
    const [busy, setBusy] = useState(false);
    const [err, setErr] = useState(null);
    const audio = useRef(null);
    const scene = story.scenes.find((x) => x.id === st?.scene_id) ?? story.scenes.find((x) => x.id === story.start);
    const who = story.characters.find((c) => c.id === scene?.character);
    useEffect(() => { setFb(null); audio.current?.pause(); }, [st?.scene_id]);

    const go = async (action, option = null) => {
        setBusy(true); setErr(null);
        try {
            const res = await drv.step(action, option);
            setSt(res.state);
            if (action !== 'next' && action !== 'restart') setFb(res.feedback ? { ...res.feedback, idx: option } : null);
            if (res.state.completed && !st?.completed) onComplete?.(res.state);
        } catch (e) {
            setErr(e.response?.data?.message ?? e.message ?? 'Something went wrong. Try again.');
        } finally { setBusy(false); }
    };

    if (!scene) return <p className="text-rose-600">This story has no scenes yet.</p>;
    const [endEmoji, endBg] = OUTCOME[scene.outcome ?? 'good'];
    const revealed = fb?.reveal ?? [];

    return (
        <div className={`overflow-hidden rounded-[2rem] bg-gradient-to-br ${scene.kind === 'end' ? endBg : 'from-sky-100 via-white to-amber-100'} ${compact ? 'p-4' : 'p-6'} shadow-soft`}>
            <div className="mb-2 flex items-center justify-between text-xs font-extrabold uppercase text-slate-500">
                <span>📖 Story · scene {Math.max(1, st?.path?.length ?? 1)}</span>
                {st?.best_score !== null && st?.best_score !== undefined && <span>⭐ Best score {st.best_score}%</span>}
            </div>
            <AnimatePresence mode="wait">
                <motion.div key={scene.id + (st?.plays ?? 0)} initial={{ opacity: 0, x: 50 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: -50 }}>
                    {scene.kind === 'end' ? (
                        <div className="py-4 text-center">
                            <div className="text-7xl">{endEmoji}</div>
                            <h3 className="mt-2 font-display text-3xl font-extrabold">{scene.title || 'The end'}</h3>
                            <p className="mx-auto mt-2 max-w-xl text-lg">{scene.text}</p>
                            {st?.score !== null && <div className="mt-3 inline-block rounded-full bg-white px-4 py-1 font-display text-xl font-extrabold text-amber-600">Score {st.score}%</div>}
                            <div className="mt-4"><button className="btn-ghost btn-sm" disabled={busy} onClick={() => go('restart')}>🔁 Play again</button></div>
                        </div>
                    ) : (
                        <div className="grid items-start gap-4 md:grid-cols-[auto,1fr]">
                            <div className="text-center">
                                <motion.div className="grid h-24 w-24 place-items-center rounded-3xl bg-white text-6xl shadow-soft" animate={{ y: [0, -6, 0] }} transition={{ duration: 2, repeat: Infinity }}>{who?.emoji ?? scene.background ?? '📖'}</motion.div>
                                {who && <div className="mt-1 font-display font-extrabold text-sky-700">{who.name}</div>}
                            </div>
                            <div>
                                {scene.background && who && <div className="mb-1 text-3xl">{scene.background}</div>}
                                {scene.title && <div className="font-display text-xl font-extrabold">{scene.title}</div>}
                                <div className="relative rounded-3xl bg-white p-5 text-lg leading-relaxed shadow-soft">{scene.text}</div>
                                {scene.image && <img src={scene.image} alt="" className="mt-3 max-h-72 w-full rounded-2xl object-cover" />}
                                {scene.audio && (
                                    <div className="mt-2">
                                        <audio ref={audio} src={scene.audio} preload="none" />
                                        <button className="btn-ghost btn-sm" onClick={() => (audio.current.paused ? audio.current.play() : audio.current.pause())}>🔊 Listen</button>
                                    </div>
                                )}

                                {scene.kind === 'question' && (
                                    <div className="mt-4 grid gap-2 sm:grid-cols-2">
                                        {scene.options.map((o, i) => {
                                            const right = revealed.includes(i) || (fb?.correct && fb.idx === i);
                                            return (
                                                <button key={i} disabled={busy || st?.answered?.correct} onClick={() => go('answer', i)}
                                                    className={`rounded-2xl border-4 bg-white p-3 text-left font-bold transition hover:-translate-y-0.5 ${right ? 'border-emerald-400' : fb?.idx === i && !fb.correct ? 'border-rose-300' : 'border-transparent'}`}>
                                                    {o.text}
                                                </button>
                                            );
                                        })}
                                    </div>
                                )}
                                {scene.kind === 'choice' && (
                                    <div className="mt-4">
                                        <div className="mb-2 text-sm font-extrabold uppercase text-violet-600">🤔 What would you do?</div>
                                        <div className="grid gap-2">{scene.choices.map((c, i) => (
                                            <button key={i} disabled={busy} onClick={() => go('choose', i)} className="rounded-2xl border-4 border-violet-100 bg-white p-3 text-left font-bold hover:border-violet-300">{c.text}</button>
                                        ))}</div>
                                    </div>
                                )}
                                {fb?.text && <motion.p initial={{ scale: 0.9, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} className={`mt-3 rounded-2xl p-3 font-bold ${fb.correct === false ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-800'}`}>{fb.text}</motion.p>}
                                {revealed.length > 0 && <p className="mt-2 text-sm font-bold text-slate-600">The right answer is shown in green. You can carry on.</p>}

                                <div className="mt-4 flex justify-end">
                                    {scene.kind === 'narration' && <button className="btn-sky" disabled={busy} onClick={() => go('next')}>Next ➡</button>}
                                    {scene.kind === 'question' && st?.answered?.can_continue && <button className="btn-sky" disabled={busy} onClick={() => go('next')}>Carry on ➡</button>}
                                </div>
                            </div>
                        </div>
                    )}
                </motion.div>
            </AnimatePresence>
            {err && <p className="mt-2 text-sm font-bold text-rose-600">{err}</p>}
        </div>
    );
}
