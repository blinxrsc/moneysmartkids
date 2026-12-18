import { useMemo, useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import { Choice, GameHeader, Result, shuffle } from './shared';

const fmt = (v) => (v < 1 ? `${Math.round(v * 100)} sen` : `RM${Number.isInteger(v) ? v : v.toFixed(2)}`);

/** Part 1: tap the jar that matches the coin/note. Part 2: Shopkeeper — give the right change. */
export default function CoinSorter({ config, onFinish }) {
    const items = config.items || [];
    const rounds = useMemo(() => shuffle([...items, ...items].slice(0, 8), 3), []);
    const shop = config.shop || [];
    const [i, setI] = useState(0);
    const [score, setScore] = useState(0);
    const [feedback, setFeedback] = useState(null);
    const total = rounds.length + shop.length;
    const done = i >= total;

    const answer = (ok, key) => {
        if (feedback) return;
        setFeedback({ key, ok });
        if (ok) setScore((s) => s + 1);
        setTimeout(() => { setFeedback(null); setI((n) => n + 1); }, 700);
    };

    if (done) return <Result score={Math.round((score / total) * 100)} onFinish={onFinish}><p className="mt-2 text-slate-600">You got {score} of {total} right.</p></Result>;

    if (i < rounds.length) {
        const coin = rounds[i];
        return (
            <div>
                <GameHeader title="🪙 Coin Sorter" progress={`${i + 1}/${total}`} score={score} />
                <p className="mb-4 text-center text-lg font-bold">Which jar does this go in?</p>
                <AnimatePresence mode="wait">
                    <motion.div key={i} initial={{ y: -120, rotate: -30, opacity: 0 }} animate={{ y: 0, rotate: 0, opacity: 1 }} exit={{ y: 160, opacity: 0 }}
                        transition={{ type: 'spring', stiffness: 120 }}
                        className={`mx-auto mb-6 grid place-items-center font-display text-2xl font-extrabold shadow-pop ${coin.value < 1 ? 'h-32 w-32 rounded-full bg-gradient-to-br from-amber-200 to-amber-400 text-amber-900' : 'h-28 w-48 rounded-2xl bg-gradient-to-br from-emerald-200 to-emerald-400 text-emerald-900'}`}>
                        <div className="text-center"><div className="text-4xl">{coin.emoji}</div>{coin.label}</div>
                    </motion.div>
                </AnimatePresence>
                <div className="grid grid-cols-3 gap-3">
                    {items.map((jar) => (
                        <Choice key={jar.label} onClick={() => answer(jar.value === coin.value, jar.label)}
                            state={feedback?.key === jar.label ? (feedback.ok ? 'right' : 'wrong') : null}>
                            🫙<br />{jar.label}
                        </Choice>
                    ))}
                </div>
            </div>
        );
    }

    const s = shop[i - rounds.length];
    const change = +(s.paid - s.price).toFixed(2);
    const options = shuffle([change, +(change + 1).toFixed(2), +Math.max(0.1, change - 0.5).toFixed(2)].filter((v, k, a) => a.indexOf(v) === k), i);
    return (
        <div>
            <GameHeader title="🏪 Shopkeeper" progress={`${i + 1}/${total}`} score={score} />
            <div className="mb-6 rounded-3xl bg-amber-50 p-6 text-center">
                <div className="text-6xl">{s.emoji}</div>
                <div className="mt-2 text-xl font-bold">{s.item} costs <b>{fmt(s.price)}</b>.</div>
                <div className="text-xl font-bold">The customer pays <b>{fmt(s.paid)}</b>. How much change?</div>
            </div>
            <div className="grid grid-cols-3 gap-3">
                {options.map((o) => (
                    <Choice key={o} onClick={() => answer(o === change, o)} state={feedback?.key === o ? (feedback.ok ? 'right' : 'wrong') : null}>{fmt(o)}</Choice>
                ))}
            </div>
        </div>
    );
}
