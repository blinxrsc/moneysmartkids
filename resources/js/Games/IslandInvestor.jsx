import { useState } from 'react';
import { motion } from 'framer-motion';
import { GameHeader, Result } from './shared';

/** Spread coins across 4 island investments, then see what each year's event does to them. */
export default function IslandInvestor({ config, onFinish }) {
    const assets = config.assets || [];
    const events = config.events || [];
    const rounds = Math.min(config.rounds || 5, events.length);
    const [round, setRound] = useState(1);
    const [holdings, setHoldings] = useState(() => Object.fromEntries(assets.map((a) => [a.key, 0])));
    const [cash, setCash] = useState(config.start || 100);
    const [plan, setPlan] = useState(() => Object.fromEntries(assets.map((a) => [a.key, 25])));
    const [lastEvent, setLastEvent] = useState(null);
    const [spreadRounds, setSpreadRounds] = useState(0);
    const start = config.start || 100;

    const total = cash + Object.values(holdings).reduce((s, v) => s + v, 0);
    const planned = Object.values(plan).reduce((s, v) => s + v, 0);

    const invest = () => {
        // Rebalance: everything is pooled, then split by the plan percentages.
        const pool = total;
        const h = Object.fromEntries(assets.map((a) => [a.key, (pool * plan[a.key]) / 100]));
        const used = Object.values(plan).filter((p) => p > 0).length;
        if (used >= 3) setSpreadRounds((s) => s + 1);
        const ev = events[round - 1];
        const after = Object.fromEntries(assets.map((a) => [a.key, Math.max(0, h[a.key] * (1 + (ev.returns[a.key] || 0) / 100))]));
        setCash(pool * (100 - planned) / 100);
        setHoldings(after);
        setLastEvent(ev);
    };

    if (round > rounds) {
        const growth = ((total - start) / start) * 100;
        const score = Math.max(0, Math.min(100, Math.round(50 + growth + spreadRounds * 6)));
        return (
            <Result score={score} onFinish={onFinish}>
                <p className="mt-2 text-slate-600">You turned {start} coins into <b>{Math.round(total)}</b> coins ({growth >= 0 ? '+' : ''}{growth.toFixed(0)}%).</p>
                <p className="text-slate-600">You spread your coins in {spreadRounds} of {rounds} years. Diversifying protects you from storms! 🌊</p>
            </Result>
        );
    }

    return (
        <div>
            <GameHeader title="🏝️ Island Investor" progress={`Year ${round}/${rounds}`} score={`${Math.round(total)} coins`} />
            {!lastEvent ? (
                <div className="rounded-3xl bg-gradient-to-b from-sky-100 to-amber-50 p-4">
                    <p className="mb-3 text-center font-bold">Split your {Math.round(total)} coins (in %). Total: <span className={planned === 100 ? 'text-emerald-600' : 'text-rose-500'}>{planned}%</span></p>
                    {assets.map((a) => (
                        <div key={a.key} className="mb-3 flex items-center gap-3 rounded-2xl bg-white p-3 shadow-soft">
                            <span className="text-4xl">{a.emoji}</span>
                            <div className="flex-1">
                                <div className="flex justify-between font-bold"><span>{a.name}</span><span className="chip bg-slate-100">Risk: {a.risk}</span></div>
                                <input type="range" min="0" max="100" step="5" value={plan[a.key]} onChange={(e) => setPlan((p) => ({ ...p, [a.key]: Number(e.target.value) }))} className="w-full accent-sky-500" />
                            </div>
                            <span className="w-12 text-right font-display text-xl font-extrabold">{plan[a.key]}%</span>
                        </div>
                    ))}
                    <button className="btn-primary w-full" disabled={planned !== 100} onClick={invest}>{planned === 100 ? 'Sail to next year ⛵' : 'Make it add up to 100%'}</button>
                </div>
            ) : (
                <motion.div initial={{ scale: 0.9, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} className="rounded-3xl bg-white p-5 shadow-soft">
                    <p className="mb-4 text-center font-display text-2xl font-extrabold">{lastEvent.text}</p>
                    <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                        {assets.map((a) => {
                            const r = lastEvent.returns[a.key] || 0;
                            return (
                                <div key={a.key} className={`rounded-2xl p-3 text-center ${r >= 0 ? 'bg-emerald-50' : 'bg-rose-50'}`}>
                                    <div className="text-3xl">{a.emoji}</div>
                                    <div className="text-sm font-bold">{a.name}</div>
                                    <div className={`font-display text-xl font-extrabold ${r >= 0 ? 'text-emerald-600' : 'text-rose-500'}`}>{r >= 0 ? '+' : ''}{r}%</div>
                                    <div className="text-sm text-slate-500">{Math.round(holdings[a.key])} coins</div>
                                </div>
                            );
                        })}
                    </div>
                    <button className="btn-sky mt-4 w-full" onClick={() => { setLastEvent(null); setRound((r) => r + 1); }}>Continue ➡</button>
                </motion.div>
            )}
        </div>
    );
}
