import { motion } from 'framer-motion';

export function GameHeader({ title, progress, score }) {
    return (
        <div className="mb-4 flex items-center justify-between gap-3">
            <div className="font-display text-xl font-extrabold">{title}</div>
            <div className="flex items-center gap-3">
                {progress && <span className="chip bg-sky-100 text-sky-700">{progress}</span>}
                {score !== undefined && <span className="chip bg-amber-100 text-amber-700">⭐ {score}</span>}
            </div>
        </div>
    );
}

export function Result({ score, onFinish, children }) {
    const pass = score >= 50;
    return (
        <motion.div initial={{ scale: 0.8, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} className="py-6 text-center">
            <div className="text-7xl">{pass ? '🏆' : '💪'}</div>
            <div className="mt-2 font-display text-3xl font-extrabold">{pass ? 'Awesome!' : 'Nice try!'}</div>
            <div className="mt-1 text-lg font-bold text-slate-600">Score: {score}/100</div>
            {children}
            <button className="btn-primary mt-6" onClick={() => onFinish(score)}>{pass ? 'Save my score 🎉' : 'Save & try again later'}</button>
        </motion.div>
    );
}

export function Choice({ children, onClick, state, className = '' }) {
    const styles = state === 'right' ? 'bg-emerald-400 text-white border-emerald-500' : state === 'wrong' ? 'bg-rose-400 text-white border-rose-500' : 'bg-white hover:bg-sky-50 border-sky-200';
    return (
        <motion.button whileHover={{ scale: 1.03 }} whileTap={{ scale: 0.95 }} animate={state === 'wrong' ? { x: [0, -8, 8, -6, 6, 0] } : {}}
            onClick={onClick} className={`rounded-2xl border-4 p-4 font-display text-xl font-extrabold shadow-pop ${styles} ${className}`}>
            {children}
        </motion.button>
    );
}

export const shuffle = (arr, seed = 7) => {
    const a = [...arr];
    let s = seed;
    for (let i = a.length - 1; i > 0; i--) {
        s = (s * 9301 + 49297) % 233280;
        const j = Math.floor((s / 233280) * (i + 1));
        [a[i], a[j]] = [a[j], a[i]];
    }
    return a;
};
