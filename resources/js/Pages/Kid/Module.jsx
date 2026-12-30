import { useState } from 'react';
import StoryPlayer, { serverDriver } from '../../Components/StoryPlayer';
import { Link, router, usePage } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import KidLayout from '../../Layouts/KidLayout';
import { Mubin } from '../../Components/ui';
import { games } from '../../Games';

const STEPS = [['lesson', '📖', 'Story', 2], ['game', '🎮', 'Game', 4], ['quiz', '🧠', 'Quiz', 4], ['mission', '🏠', 'Mission', 2]];
const shortDate = (d) => d ? new Date(d + 'T00:00:00').toLocaleDateString('en-MY', { day: 'numeric', month: 'short' }) : '';

function WeekStrip({ weeks, currentWeek }) {
    return (
        <div className="my-5 grid grid-cols-2 gap-2 sm:grid-cols-4">
            {weeks.map((w) => (
                <div key={w.week} className={`rounded-2xl p-3 ${currentWeek === w.week ? 'bg-amber-300 text-amber-950 shadow-pop' : w.open ? 'bg-white' : 'bg-white/60 text-slate-400'}`}>
                    <div className="flex items-center justify-between text-xs font-extrabold uppercase">
                        <span>Week {w.week}</span>
                        <span>{currentWeek === w.week ? '⭐ Now' : w.open ? '✓ Open' : `🔒 ${shortDate(w.starts_on)}`}</span>
                    </div>
                    <div className="mt-1 font-display text-lg font-extrabold leading-tight">{w.emoji} {w.title}</div>
                    <div className="text-xs font-bold opacity-80">{w.mode} · {w.duration}</div>
                </div>
            ))}
        </div>
    );
}

function Locked({ week }) {
    return (
        <div className="rounded-3xl bg-white p-8 text-center shadow-soft">
            <div className="text-6xl">🔒</div>
            <div className="mt-2 font-display text-2xl font-extrabold">Opens {week?.starts_on ? `on ${shortDate(week.starts_on)}` : 'soon'}</div>
            <p className="mt-1 font-bold text-slate-500">This is part of Week {week?.week}: {week?.title}. Mubin is getting it ready! 🐷</p>
        </div>
    );
}

function Lesson({ lessons, onDone, moduleId }) {
    const [i, setI] = useState(0);
    const [finished, setFinished] = useState(() => Object.fromEntries(lessons.filter((x) => x.storyState?.completed).map((x) => [x.uid, true])));
    const l = lessons[i];
    if (!l) return <button className="btn-primary" onClick={onDone}>Next ➡</button>;
    const blocked = l.type === 'interactive' && l.story && !finished[l.uid];
    if (l.type === 'interactive' && l.story) {
        return (
            <div>
                <div className="mb-2 font-display text-2xl font-extrabold text-sky-600">{l.title}</div>
                <StoryPlayer key={l.uid} story={l.story} initialState={l.storyState} driver={serverDriver(moduleId, l.uid)} onComplete={() => setFinished((f) => ({ ...f, [l.uid]: true }))} />
                <div className="mt-6 flex items-center justify-between">
                    <button className="btn-ghost btn-sm" disabled={i === 0} onClick={() => setI(i - 1)}>⬅ Back</button>
                    <div className="flex gap-2">{lessons.map((_, k) => <span key={k} className={`h-3 w-3 rounded-full ${k === i ? 'bg-sky-500' : 'bg-slate-200'}`} />)}</div>
                    {blocked ? <span className="text-sm font-bold text-slate-500">Finish the story to carry on 📖</span>
                        : i < lessons.length - 1 ? <button className="btn-sky btn-sm" onClick={() => setI(i + 1)}>Next ➡</button> : <button className="btn-primary btn-sm" onClick={onDone}>I've got it! ✅</button>}
                </div>
            </div>
        );
    }
    const isYoutube = l.media && /youtube\.com|youtu\.be/.test(l.media);
    const embed = isYoutube ? l.media.replace('watch?v=', 'embed/').replace('youtu.be/', 'www.youtube.com/embed/') : null;
    return (
        <div>
            <AnimatePresence mode="wait">
                <motion.div key={i} initial={{ opacity: 0, x: 60 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: -60 }} className="grid items-center gap-6 md:grid-cols-[auto,1fr]">
                    <div className="text-center"><Mubin size={170} mood={i % 2 ? 'wow' : 'happy'} /><div className="mt-1 font-display font-extrabold text-sky-600">Mubin says…</div></div>
                    <div className="relative rounded-3xl bg-white p-6 text-lg leading-relaxed shadow-soft">
                        <div className="mb-2 font-display text-2xl font-extrabold text-sky-600">{l.title}</div>
                        {l.body && <p className="whitespace-pre-line">{l.body}</p>}
                        {l.type === 'video' && l.media && (embed ? <iframe className="mt-3 aspect-video w-full rounded-2xl" src={embed} allowFullScreen title={l.title} /> : <video className="mt-3 w-full rounded-2xl" src={l.media} controls />)}
                        {l.type === 'image' && l.media && <img className="mt-3 w-full rounded-2xl" src={l.media} alt={l.title} />}
                        {l.type === 'pdf' && l.media && <a className="btn-sky btn-sm mt-3" href={l.media} target="_blank" rel="noreferrer">📄 Open worksheet</a>}
                    </div>
                </motion.div>
            </AnimatePresence>
            <div className="mt-6 flex items-center justify-between">
                <button className="btn-ghost btn-sm" disabled={i === 0} onClick={() => setI(i - 1)}>⬅ Back</button>
                <div className="flex gap-2">{lessons.map((_, k) => <span key={k} className={`h-3 w-3 rounded-full ${k === i ? 'bg-sky-500' : 'bg-slate-200'}`} />)}</div>
                {i < lessons.length - 1 ? <button className="btn-sky btn-sm" onClick={() => setI(i + 1)}>Next ➡</button> : <button className="btn-primary btn-sm" onClick={onDone}>I've got it! ✅</button>}
            </div>
        </div>
    );
}

function Quiz({ module }) {
    const { flash } = usePage().props;
    const [answers, setAnswers] = useState({});
    const result = flash?.quizResult;
    const all = module.questions.every((q) => answers[q.id] !== undefined);
    const submit = () => router.post(route('kid.module.quiz', module.id), { answers }, { preserveScroll: true, preserveState: true });
    const byId = Object.fromEntries((result?.results || []).map((r) => [r.id, r]));

    return (
        <div className="space-y-4">
            {module.questions.map((q, n) => (
                <div key={q.id} className="rounded-3xl bg-white p-5 shadow-soft">
                    <div className="mb-3 font-display text-xl font-extrabold">{n + 1}. {q.question}</div>
                    <div className="grid gap-2 sm:grid-cols-3">
                        {q.options.map((o, k) => {
                            const r = byId[q.id];
                            const chosen = answers[q.id] === k;
                            const cls = r ? (k === r.correct_index ? 'border-emerald-400 bg-emerald-50' : chosen ? 'border-rose-400 bg-rose-50' : 'border-slate-100') : chosen ? 'border-sky-400 bg-sky-50' : 'border-slate-100 hover:border-sky-200';
                            return <button key={k} onClick={() => !result && setAnswers({ ...answers, [q.id]: k })} className={`rounded-2xl border-4 p-3 text-left font-bold ${cls}`}>{o}</button>;
                        })}
                    </div>
                    {byId[q.id] && <p className={`mt-2 font-semibold ${byId[q.id].correct ? 'text-emerald-600' : 'text-rose-500'}`}>{byId[q.id].correct ? '✅ ' : '❌ '}{byId[q.id].explanation}</p>}
                </div>
            ))}
            {result ? (
                <div className="rounded-3xl bg-white p-5 text-center shadow-soft">
                    <div className="font-display text-2xl font-extrabold">{result.passed ? `🎉 ${result.right}/${result.total} — you passed!` : `${result.right}/${result.total} — so close!`}</div>
                    {result.passed && <a href="#mission" className="btn-coin mt-3" onClick={(e) => { e.preventDefault(); document.querySelector('[data-step=mission]')?.click(); }}>Next: home mission 🏠</a>}
                    {!result.passed && <button className="btn-sky mt-3" onClick={() => router.reload({ only: ['module', 'progress'], onFinish: () => setAnswers({}) })}>Try again 🔁</button>}
                </div>
            ) : (
                <button className="btn-primary w-full" disabled={!all} onClick={submit}>Check my answers 🧠</button>
            )}
        </div>
    );
}

function Mission({ module, status }) {
    const [note, setNote] = useState('');
    return (
        <div className="rounded-3xl bg-gradient-to-br from-amber-100 to-pink-100 p-6 text-center shadow-soft">
            <div className="text-6xl">🏠</div>
            <div className="mt-2 font-display text-2xl font-extrabold">Real-life mission</div>
            <p className="mx-auto mt-2 max-w-lg text-lg font-semibold">{module.mission}</p>
            <p className="mt-1 font-bold text-amber-700">Your parent confirms it → +50 BP bonus!</p>
            {status === 'submitted' && <div className="chip mt-4 bg-sky-100 text-sky-700">⏳ Waiting for your parent to check</div>}
            {status === 'confirmed' && <div className="chip mt-4 bg-emerald-100 text-emerald-700">✅ Mission confirmed!</div>}
            {['none', 'rejected'].includes(status) && (
                <div className="mx-auto mt-4 max-w-md">
                    {status === 'rejected' && <p className="mb-2 font-bold text-rose-500">Your parent asked you to try again.</p>}
                    <textarea className="input" rows="2" placeholder="Tell your parent what you did (optional)" value={note} onChange={(e) => setNote(e.target.value)} />
                    <button className="btn-coin mt-3 w-full" onClick={() => router.post(route('kid.module.mission', module.id), { note }, { preserveScroll: true })}>I did my mission! 📨</button>
                </div>
            )}
        </div>
    );
}

export default function Module({ module, progress, weeks, currentWeek, storyOpen, playOpen, sequence }) {
    const firstOpen = !progress.lesson ? 'lesson' : !progress.game ? (playOpen ? 'game' : 'mission') : progress.quiz_score === null ? 'quiz' : 'mission';
    const weekOf = (n) => weeks.find((w) => w.week === n);
    const isOpen = (key) => (STEPS.find((x) => x[0] === key)[3] === 4 ? playOpen : storyOpen);
    const [step, setStep] = useState(firstOpen);
    const [playing, setPlaying] = useState(false);
    const Game = games[module.game_key];
    const hasQuizResult = !!usePage().props.flash?.quizResult;
    const doneMap = { lesson: progress.lesson, game: progress.game, quiz: progress.quiz_score !== null, mission: progress.mission_status === 'confirmed' };

    const finishLesson = () => router.post(route('kid.module.lesson', module.id), {}, { preserveScroll: true, onSuccess: () => setStep('game') });
    const finishGame = (score) => router.post(route('kid.module.game', module.id), { score }, { preserveScroll: true, onSuccess: () => { setPlaying(false); if (score >= 50) setStep('quiz'); } });

    return (
        <KidLayout title={module.title}>
            <Link href={route('kid.home')} className="font-bold text-sky-600">⬅ Adventure map</Link>
            <div className="mt-3 flex items-center gap-4">
                <motion.span className="text-6xl" animate={{ rotate: [0, -10, 10, 0] }} transition={{ duration: 2.5, repeat: Infinity }}>{module.emoji}</motion.span>
                <div>
                    <div className="text-sm font-extrabold uppercase text-slate-500">{sequence ? `Month ${sequence}` : 'Extra adventure'}</div>
                    <h1 className="text-3xl font-extrabold sm:text-4xl">{module.title}</h1>
                </div>
                {progress.completed && <span className="chip ml-auto bg-emerald-100 text-lg text-emerald-700">✅ Complete</span>}
            </div>

            <WeekStrip weeks={weeks} currentWeek={currentWeek} />
            {weekOf(1)?.open && currentWeek === 1 && (
                <p className="mb-4 rounded-2xl bg-sky-50 p-3 font-bold text-sky-800">🏫 This week: your class at the centre with your teacher. The story opens in Week 2!</p>
            )}
            {currentWeek === 3 && (
                <p className="mb-4 rounded-2xl bg-violet-50 p-3 font-bold text-violet-800">💬 This week: your live online class. Your teacher will share the link with your parent.</p>
            )}

            <div className="my-6 grid grid-cols-4 gap-2">
                {STEPS.map(([key, emoji, label, wk], i) => (
                    <button key={key} data-step={key} onClick={() => { setStep(key); setPlaying(false); }}
                        className={`relative rounded-2xl p-3 text-center font-display font-extrabold transition ${step === key ? 'bg-sky-500 text-white shadow-pop' : doneMap[key] ? 'bg-emerald-100 text-emerald-700' : 'bg-white text-slate-500'}`}>
                        <div className="text-2xl">{doneMap[key] ? '✅' : isOpen(key) ? emoji : '🔒'}</div>
                        <div className="text-sm sm:text-base">{i + 1}. {label}</div>
                    </button>
                ))}
            </div>

            <AnimatePresence mode="wait">
                <motion.div key={step + playing} initial={{ opacity: 0, y: 20 }} animate={{ opacity: 1, y: 0 }} exit={{ opacity: 0, y: -20 }}>
                    {!isOpen(step) && <Locked week={weekOf(STEPS.find((x) => x[0] === step)[3])} />}
                    {isOpen(step) && step === 'lesson' && <Lesson lessons={module.lessons} onDone={finishLesson} moduleId={module.id} />}
                    {isOpen(step) && step === 'game' && (
                        <div className="rounded-[2rem] bg-white/90 p-5 shadow-soft">
                            {playing && Game ? <Game config={module.game_config || {}} onFinish={finishGame} /> : (
                                <div className="py-6 text-center">
                                    <div className="text-7xl">🎮</div>
                                    <p className="mt-3 text-lg font-bold">{progress.game ? `Best score: ${progress.game_score}/100. Play again?` : 'Score 50 or more to unlock the quiz!'}</p>
                                    <button className="btn-coin mt-4" onClick={() => setPlaying(true)}>{progress.game ? 'Play again' : 'Start the game!'} 🚀</button>
                                </div>
                            )}
                        </div>
                    )}
                    {isOpen(step) && step === 'quiz' && (progress.quiz_score !== null && !hasQuizResult ? (
                        <div className="rounded-3xl bg-white p-6 text-center shadow-soft">
                            <div className="text-6xl">🧠</div>
                            <div className="mt-2 font-display text-2xl font-extrabold">Quiz passed: {progress.quiz_score}/{module.questions.length}</div>
                            <button className="btn-sky mt-4" onClick={() => setStep('mission')}>Go to mission ➡</button>
                        </div>
                    ) : <Quiz module={module} />)}
                    {isOpen(step) && step === 'mission' && <Mission module={module} status={progress.mission_status} />}
                </motion.div>
            </AnimatePresence>

            {(!progress.lesson || !progress.game || progress.quiz_score === null) && (
                <p className="mt-6 text-center font-bold text-slate-500">Finish the story, game and quiz to earn <span className="text-amber-600">🪙 {module.bonus_points} BP</span>!</p>
            )}
        </KidLayout>
    );
}
