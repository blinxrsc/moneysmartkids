import { useState } from 'react';
import { motion } from 'framer-motion';
import { Choice, GameHeader, Result } from './shared';

/** Explore simple vs compound interest with a slider, then answer 3 challenges. */
export default function MoneyTree({ config, onFinish }) {
    const rate = config.rate || 5;
    const deposit = config.deposit || 100;
    const maxYears = config.max_years || 20;
    const challenges = config.challenges || [];
    const [years, setYears] = useState(5);
    const [explored, setExplored] = useState(false);
    const [c, setC] = useState(0);
    const [score, setScore] = useState(0);
    const [picked, setPicked] = useState(null);

    const simple = deposit + deposit * (rate / 100) * years;
    const compound = deposit * Math.pow(1 + rate / 100, years);
    const bars = Array.from({ length: maxYears + 1 }, (_, y) => ({ y, s: deposit + deposit * (rate / 100) * y, c: deposit * Math.pow(1 + rate / 100, y) }));
    const top = bars[maxYears].c;

    if (!explored) {
        return (
            <div>
                <GameHeader title="🌳 Money Tree" />
                <p className="mb-3 text-center font-bold">You save RM{deposit} at {rate}% a year. Slide to travel through time!</p>
                <div className="flex h-56 items-end gap-1 rounded-3xl bg-gradient-to-b from-sky-50 to-emerald-50 p-4">
                    {bars.map((b) => (
                        <div key={b.y} className="flex flex-1 items-end gap-px" title={`Year ${b.y}`}>
                            <motion.div className={`flex-1 rounded-t ${b.y <= years ? 'bg-sky-300' : 'bg-slate-200'}`} animate={{ height: `${(b.s / top) * 180}px` }} />
                            <motion.div className={`flex-1 rounded-t ${b.y <= years ? 'bg-emerald-400' : 'bg-slate-200'}`} animate={{ height: `${(b.c / top) * 180}px` }} />
                        </div>
                    ))}
                </div>
                <input type="range" min="0" max={maxYears} value={years} onChange={(e) => setYears(Number(e.target.value))} className="mt-4 w-full accent-emerald-500" />
                <div className="mt-2 grid grid-cols-3 gap-3 text-center">
                    <div className="rounded-2xl bg-white p-3 shadow-soft"><div className="text-sm font-bold text-slate-500">Years</div><div className="font-display text-2xl font-extrabold">{years}</div></div>
                    <div className="rounded-2xl bg-sky-100 p-3"><div className="text-sm font-bold text-sky-700">Simple</div><div className="font-display text-2xl font-extrabold">RM{simple.toFixed(2)}</div></div>
                    <div className="rounded-2xl bg-emerald-100 p-3"><div className="text-sm font-bold text-emerald-700">Compound</div><div className="font-display text-2xl font-extrabold">RM{compound.toFixed(2)}</div></div>
                </div>
                <p className="mt-3 text-center text-slate-600">Compounding earns interest on your interest. The gap grows every year! 🌱➡🌳</p>
                <button className="btn-primary mt-4 w-full" disabled={years < 10} onClick={() => setExplored(true)}>{years < 10 ? 'Slide to at least 10 years to continue' : 'I get it — challenge me! 🧠'}</button>
            </div>
        );
    }

    if (c >= challenges.length) return <Result score={Math.round(40 + (score / Math.max(1, challenges.length)) * 60)} onFinish={onFinish}><p className="mt-2 text-slate-600">{score}/{challenges.length} challenges right.</p></Result>;
    const ch = challenges[c];
    return (
        <div>
            <GameHeader title="🌳 Money Tree challenge" progress={`${c + 1}/${challenges.length}`} score={score} />
            <p className="mb-5 rounded-3xl bg-emerald-50 p-5 text-center text-lg font-bold">{ch.q}</p>
            <div className="grid gap-3 sm:grid-cols-3">
                {ch.options.map((o, k) => (
                    <Choice key={k} state={picked === null ? null : k === ch.answer ? 'right' : picked === k ? 'wrong' : null}
                        onClick={() => { if (picked !== null) return; setPicked(k); if (k === ch.answer) setScore((s) => s + 1); setTimeout(() => { setPicked(null); setC((n) => n + 1); }, 1000); }}>{o}</Choice>
                ))}
            </div>
        </div>
    );
}
