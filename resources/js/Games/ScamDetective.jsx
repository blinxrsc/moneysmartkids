import { useState } from 'react';
import { motion } from 'framer-motion';
import { GameHeader, Result } from './shared';

/** Read each message and decide: safe or scam? */
export default function ScamDetective({ config, onFinish }) {
    const msgs = config.messages || [];
    const [i, setI] = useState(0);
    const [score, setScore] = useState(0);
    const [verdict, setVerdict] = useState(null);

    const judge = (isScam) => {
        if (verdict) return;
        const ok = msgs[i].scam === isScam;
        if (ok) setScore((s) => s + 1);
        setVerdict({ ok, why: msgs[i].why });
    };

    if (i >= msgs.length) return <Result score={Math.round((score / msgs.length) * 100)} onFinish={onFinish}><p className="mt-2 text-slate-600">You cracked {score} of {msgs.length} cases, Detective! 🕵️</p></Result>;
    const m = msgs[i];
    return (
        <div>
            <GameHeader title="🕵️ Scam Detective" progress={`Case ${i + 1}/${msgs.length}`} score={score} />
            <div className="mx-auto max-w-md rounded-[2rem] border-8 border-slate-800 bg-slate-100 p-4 shadow-soft">
                <div className="mb-3 text-center text-xs font-bold text-slate-500">📱 New message</div>
                <motion.div key={i} initial={{ x: -40, opacity: 0 }} animate={{ x: 0, opacity: 1 }} className="rounded-2xl rounded-tl-none bg-white p-4 shadow">
                    <div className="mb-1 text-sm font-extrabold text-sky-600">{m.from}</div>
                    <div className="text-lg">{m.text}</div>
                </motion.div>
            </div>
            {!verdict ? (
                <div className="mx-auto mt-5 grid max-w-md grid-cols-2 gap-4">
                    <button className="btn-primary" onClick={() => judge(false)}>✅ Safe</button>
                    <button className="btn-berry" onClick={() => judge(true)}>🚨 Scam!</button>
                </div>
            ) : (
                <motion.div initial={{ scale: 0.8 }} animate={{ scale: 1 }} className="mx-auto mt-5 max-w-md rounded-2xl bg-white p-4 text-center shadow-soft">
                    <div className={`font-display text-2xl font-extrabold ${verdict.ok ? 'text-emerald-600' : 'text-rose-500'}`}>{verdict.ok ? 'Case solved! 🎉' : 'Not quite! 🔍'}</div>
                    <p className="text-slate-600">{verdict.why}</p>
                    <button className="btn-sky btn-sm mt-3" onClick={() => { setVerdict(null); setI((n) => n + 1); }}>Next case ➡</button>
                </motion.div>
            )}
        </div>
    );
}
