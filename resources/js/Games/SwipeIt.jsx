import { useState } from 'react';
import { AnimatePresence, motion } from 'framer-motion';
import { GameHeader, Result } from './shared';

/** Swipe (or tap) each item to NEED or WANT. */
export default function SwipeIt({ config, onFinish }) {
    const items = config.items || [];
    const [i, setI] = useState(0);
    const [score, setScore] = useState(0);
    const [last, setLast] = useState(null);
    const [dir, setDir] = useState(0);

    const pick = (answer) => {
        if (last) return;
        const item = items[i];
        const ok = item.answer === answer;
        setDir(answer === 'need' ? -1 : 1);
        setLast({ ok, why: item.why });
        if (ok) setScore((s) => s + 1);
        setTimeout(() => { setLast(null); setI((n) => n + 1); }, 1300);
    };

    if (i >= items.length) return <Result score={Math.round((score / items.length) * 100)} onFinish={onFinish}><p className="mt-2 text-slate-600">{score} of {items.length} sorted right!</p></Result>;
    const item = items[i];

    return (
        <div>
            <GameHeader title="🤔 Swipe It!" progress={`${i + 1}/${items.length}`} score={score} />
            <p className="mb-3 text-center font-bold text-slate-600">Drag the card left for NEED or right for WANT — or tap a button.</p>
            <div className="relative mx-auto h-72 max-w-sm">
                <AnimatePresence custom={dir}>
                    <motion.div key={i} drag="x" dragConstraints={{ left: 0, right: 0 }} dragElastic={0.9}
                        onDragEnd={(e, info) => { if (info.offset.x < -90) pick('need'); else if (info.offset.x > 90) pick('want'); }}
                        initial={{ scale: 0.8, opacity: 0, y: 30 }} animate={{ scale: 1, opacity: 1, y: 0, rotate: 0 }}
                        exit={{ x: dir * 400, rotate: dir * 25, opacity: 0 }} transition={{ type: 'spring', stiffness: 200, damping: 20 }}
                        className="absolute inset-0 grid cursor-grab place-items-center rounded-3xl border-4 border-white bg-gradient-to-br from-sky-100 to-violet-100 shadow-soft active:cursor-grabbing">
                        <div className="text-center">
                            <div className="text-8xl">{item.emoji}</div>
                            <div className="mt-3 font-display text-3xl font-extrabold">{item.name}</div>
                        </div>
                    </motion.div>
                </AnimatePresence>
            </div>
            <div className="h-10 text-center">
                {last && <motion.div initial={{ scale: 0 }} animate={{ scale: 1 }} className={`mt-3 font-bold ${last.ok ? 'text-emerald-600' : 'text-rose-500'}`}>{last.ok ? '✅ Yes! ' : '❌ Oops! '}{last.why}</motion.div>}
            </div>
            <div className="mt-4 grid grid-cols-2 gap-4">
                <button className="btn-sky" onClick={() => pick('need')}>⬅ NEED</button>
                <button className="btn-berry" onClick={() => pick('want')}>WANT ➡</button>
            </div>
        </div>
    );
}
