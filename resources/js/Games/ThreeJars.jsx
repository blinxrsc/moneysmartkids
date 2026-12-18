import { useState } from 'react';
import { motion } from 'framer-motion';
import { GameHeader, Result } from './shared';

const JARS = [['spend', '🛍️', 'Spend', 'bg-sky-400'], ['save', '🏦', 'Save', 'bg-emerald-400'], ['share', '💝', 'Share', 'bg-pink-400']];

/** Split weekly pocket money into Spend / Save / Share, survive surprise events, and reach the goal. */
export default function ThreeJars({ config, onFinish }) {
    const weeks = config.weeks || 4;
    const allowance = config.allowance || 10;
    const goal = config.goal || { name: 'Goal', emoji: '🎯', price: 12 };
    const events = config.events || [];
    const [week, setWeek] = useState(1);
    const [split, setSplit] = useState({ spend: 4, save: 5, share: 1 });
    const [jars, setJars] = useState({ spend: 0, save: 0, share: 0 });
    const [phase, setPhase] = useState('split'); // split | event
    const [log, setLog] = useState([]);
    const [problems, setProblems] = useState(0);
    const used = split.spend + split.save + split.share;

    const confirmSplit = () => {
        setJars((j) => ({ spend: j.spend + split.spend, save: j.save + split.save, share: j.share + split.share }));
        setPhase('event');
    };

    const handleEvent = (ev, choice) => {
        let j = { ...jars };
        let note;
        if (ev.jar === 'gift') {
            j[choice] += ev.amount;
            note = `Put the RM${ev.amount} gift in ${choice.toUpperCase()}.`;
        } else if (j[ev.jar] >= ev.amount) {
            j[ev.jar] -= ev.amount;
            note = `Paid RM${ev.amount} from ${ev.jar.toUpperCase()} ✅`;
        } else if (ev.jar === 'spend' && j.save >= ev.amount) {
            j.save -= ev.amount;
            setProblems((p) => p + 1);
            note = `Not enough in SPEND — had to take RM${ev.amount} from SAVE 😬`;
        } else {
            setProblems((p) => p + 1);
            note = `Couldn't pay for it 😢`;
        }
        setJars(j);
        setLog((l) => [note, ...l]);
        setWeek((w) => w + 1);
        setPhase('split');
    };

    if (week > weeks) {
        const reached = jars.save >= goal.price;
        const score = Math.max(0, Math.min(100, (reached ? 70 : Math.round((jars.save / goal.price) * 60)) + (jars.share > 0 ? 15 : 0) + (problems === 0 ? 15 : 0)));
        return (
            <Result score={score} onFinish={onFinish}>
                <p className="mt-2 text-slate-600">Save jar: <b>RM{jars.save}</b> — {reached ? `you can buy the ${goal.name} ${goal.emoji}!` : `RM${goal.price - jars.save} short of the ${goal.name}.`}</p>
                <p className="text-slate-600">Shared: RM{jars.share} · Budget problems: {problems}</p>
            </Result>
        );
    }

    const ev = events[(week - 1) % Math.max(1, events.length)];
    return (
        <div>
            <GameHeader title="🫙 Three Jars" progress={`Week ${week}/${weeks}`} />
            <div className="mb-4 flex items-center justify-between rounded-2xl bg-amber-50 p-3 font-bold">
                <span>Goal: {goal.emoji} {goal.name} (RM{goal.price})</span>
                <span className="text-emerald-700">Saved RM{jars.save}</span>
            </div>
            <div className="mb-4 grid grid-cols-3 gap-3">
                {JARS.map(([k, e, label, color]) => (
                    <div key={k} className="rounded-3xl bg-white p-3 text-center shadow-soft">
                        <div className="text-3xl">{e}</div>
                        <div className="font-display font-extrabold">{label}</div>
                        <div className="relative mx-auto mt-2 h-24 w-16 overflow-hidden rounded-b-2xl rounded-t-lg border-4 border-slate-200 bg-slate-50">
                            <motion.div className={`absolute bottom-0 w-full ${color}`} animate={{ height: `${Math.min(100, jars[k] * 6)}%` }} />
                        </div>
                        <div className="mt-1 font-display text-xl font-extrabold">RM{jars[k]}</div>
                    </div>
                ))}
            </div>
            {phase === 'split' ? (
                <div className="rounded-3xl bg-sky-50 p-4">
                    <p className="mb-3 font-bold">You got RM{allowance} pocket money! Split it ({used}/{allowance} used):</p>
                    {JARS.map(([k, e, label]) => (
                        <div key={k} className="mb-2 flex items-center gap-3">
                            <span className="w-24 font-bold">{e} {label}</span>
                            <input type="range" min="0" max={allowance} value={split[k]} className="flex-1 accent-emerald-500"
                                onChange={(ev2) => setSplit((s) => ({ ...s, [k]: Number(ev2.target.value) }))} />
                            <span className="w-14 text-right font-display text-lg font-extrabold">RM{split[k]}</span>
                        </div>
                    ))}
                    <button className="btn-primary mt-3 w-full" disabled={used !== allowance} onClick={confirmSplit}>
                        {used === allowance ? 'Fill the jars! 🫙' : used > allowance ? `Too much by RM${used - allowance}` : `RM${allowance - used} left to place`}
                    </button>
                </div>
            ) : (
                <motion.div initial={{ scale: 0.9 }} animate={{ scale: 1 }} className="rounded-3xl bg-violet-50 p-4 text-center">
                    <div className="text-4xl">⚡</div>
                    <p className="my-2 text-lg font-bold">{ev.text}</p>
                    {ev.jar === 'gift' ? (
                        <div className="grid grid-cols-3 gap-2">{JARS.map(([k, e, label]) => <button key={k} className="btn-ghost btn-sm" onClick={() => handleEvent(ev, k)}>{e} {label}</button>)}</div>
                    ) : (
                        <button className="btn-sky" onClick={() => handleEvent(ev)}>Pay from {ev.jar.toUpperCase()} jar</button>
                    )}
                </motion.div>
            )}
            {log[0] && <p className="mt-3 text-center font-semibold text-slate-600">{log[0]}</p>}
        </div>
    );
}
