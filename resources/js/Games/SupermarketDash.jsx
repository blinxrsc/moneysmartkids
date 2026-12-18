import { useState } from 'react';
import { motion } from 'framer-motion';
import { GameHeader, Result } from './shared';

/** For each item on the list pick the better-value option, staying within budget. */
export default function SupermarketDash({ config, onFinish }) {
    const list = config.list || [];
    const budget = config.budget || 25;
    const [i, setI] = useState(0);
    const [spent, setSpent] = useState(0);
    const [good, setGood] = useState(0);
    const [tip, setTip] = useState(null);

    const pick = (opt, item) => {
        if (tip) return;
        const unit = (o) => o.price / o.units;
        const best = item.options.reduce((a, b) => (unit(a) <= unit(b) ? a : b));
        const ok = opt === best;
        if (ok) setGood((g) => g + 1);
        setSpent((s) => +(s + opt.price).toFixed(2));
        setTip({ ok, text: item.options.map((o) => `${o.name}: RM${unit(o).toFixed(o.units > 50 ? 4 : 2)} per ${o.units > 50 ? 'gram' : 'unit'}`).join(' · ') });
    };

    if (i >= list.length) {
        const within = spent <= budget;
        const score = Math.round((good / list.length) * 80) + (within ? 20 : 0);
        return <Result score={score} onFinish={onFinish}><p className="mt-2 text-slate-600">Best deals: {good}/{list.length} · Spent RM{spent.toFixed(2)} of RM{budget} {within ? '✅' : '❌ over budget'}</p></Result>;
    }

    const item = list[i];
    return (
        <div>
            <GameHeader title="🛒 Supermarket Dash" progress={`${i + 1}/${list.length}`} score={`RM${spent.toFixed(2)} / RM${budget}`} />
            <div className="mb-2 h-3 overflow-hidden rounded-full bg-slate-100">
                <motion.div className={`h-full ${spent > budget ? 'bg-rose-400' : 'bg-emerald-400'}`} animate={{ width: `${Math.min(100, (spent / budget) * 100)}%` }} />
            </div>
            <p className="my-4 text-center text-xl font-bold">{item.emoji} Pick the best deal for <b>{item.item}</b></p>
            <div className="grid gap-4 sm:grid-cols-2">
                {item.options.map((o) => (
                    <motion.button key={o.name} whileHover={{ y: -4 }} whileTap={{ scale: 0.95 }} onClick={() => pick(o, item)}
                        className={`rounded-3xl border-4 bg-white p-5 text-center shadow-pop ${o.name.includes('SALE') ? 'border-rose-300' : 'border-sky-200'}`}>
                        {o.name.includes('SALE') && <div className="chip mb-2 bg-rose-500 text-white">🔥 SALE!</div>}
                        <div className="text-5xl">{item.emoji}</div>
                        <div className="mt-2 font-display text-xl font-extrabold">{o.name}</div>
                        <div className="font-display text-2xl font-extrabold text-emerald-600">RM{o.price.toFixed(2)}</div>
                    </motion.button>
                ))}
            </div>
            {tip && (
                <motion.div initial={{ opacity: 0 }} animate={{ opacity: 1 }} className="mt-4 rounded-2xl bg-slate-50 p-4 text-center">
                    <div className={`font-bold ${tip.ok ? 'text-emerald-600' : 'text-rose-500'}`}>{tip.ok ? '✅ Best value!' : '❌ The other one was better value.'}</div>
                    <div className="text-sm text-slate-600">{tip.text}</div>
                    <button className="btn-sky btn-sm mt-3" onClick={() => { setTip(null); setI((n) => n + 1); }}>Next item ➡</button>
                </motion.div>
            )}
        </div>
    );
}
