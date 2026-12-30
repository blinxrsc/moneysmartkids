import { useEffect, useRef, useState } from 'react';
import { usePage } from '@inertiajs/react';
import { AnimatePresence, motion, useSpring, useTransform } from 'framer-motion';
import confetti from 'canvas-confetti';

export const rm = (n) => 'RM' + Number(n || 0).toFixed(2);
export const bp = (n) => Number(n || 0).toLocaleString('en-MY') + ' BP';
export const date = (iso) => (iso ? new Date(iso).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' }) : '');
export const ago = (iso) => {
    const s = (Date.now() - new Date(iso).getTime()) / 1000;
    if (s < 60) return 'just now';
    if (s < 3600) return Math.floor(s / 60) + 'm ago';
    if (s < 86400) return Math.floor(s / 3600) + 'h ago';
    return Math.floor(s / 86400) + 'd ago';
};

export function celebrate() {
    const colors = ['#10b981', '#fbbf24', '#38bdf8', '#f472b6', '#a78bfa'];
    confetti({ particleCount: 120, spread: 80, origin: { y: 0.6 }, colors });
    setTimeout(() => confetti({ particleCount: 60, angle: 60, spread: 60, origin: { x: 0 }, colors }), 200);
    setTimeout(() => confetti({ particleCount: 60, angle: 120, spread: 60, origin: { x: 1 }, colors }), 300);
}

/** Floating coins, stars and piggy banks in the background. */
export function FloatingBg({ items = ['🪙', '⭐', '🌱', '💰', '✨', '🎯', '💎', '🏦'] }) {
    const spots = [
        [6, 12], [88, 8], [14, 72], [80, 64], [46, 6], [92, 88], [4, 42], [62, 92],
    ];
    return (
        <div aria-hidden className="pointer-events-none fixed inset-0 -z-10 overflow-hidden">
            <div className="absolute -left-24 -top-24 h-96 w-96 rounded-full bg-sky-200/50 blur-3xl" />
            <div className="absolute -right-24 top-1/3 h-96 w-96 rounded-full bg-amber-200/50 blur-3xl" />
            <div className="absolute bottom-0 left-1/3 h-80 w-80 rounded-full bg-emerald-200/50 blur-3xl" />
            {spots.map(([x, y], i) => (
                <span key={i} className="absolute animate-floaty text-3xl opacity-40 sm:text-4xl"
                    style={{ left: `${x}%`, top: `${y}%`, animationDelay: `${i * 0.7}s`, animationDuration: `${5 + (i % 4)}s` }}>
                    {items[i % items.length]}
                </span>
            ))}
        </div>
    );
}

/** Mubin — the Money Smart Kids mascot. `size` is his height in pixels. */
export function Mubin({ size = 120, mood = 'happy', className = '', bubble }) {
    return (
        <div className={`relative inline-block ${className}`} style={{ height: size }}>
            <motion.img src="/images/brand/mubin.png" alt="Mubin, the Money Smart Kids mascot" draggable="false"
                style={{ height: size, width: 'auto' }} className="select-none drop-shadow-[0_10px_12px_rgba(15,23,42,0.18)]"
                animate={mood === 'wow' ? { y: [0, -10, 0], scale: [1, 1.04, 1] } : { y: [0, -6, 0], rotate: [0, -2, 2, 0] }}
                transition={{ duration: mood === 'wow' ? 1.6 : 3, repeat: Infinity, ease: 'easeInOut' }} />
            {bubble && (
                <motion.div initial={{ scale: 0, opacity: 0 }} animate={{ scale: 1, opacity: 1 }} transition={{ delay: 0.4, type: 'spring' }}
                    className="absolute -top-2 left-[70%] whitespace-nowrap rounded-2xl rounded-bl-none bg-white px-3 py-2 font-display text-sm font-extrabold text-slate-800 shadow-soft sm:text-base">
                    {bubble}
                </motion.div>
            )}
        </div>
    );
}

/** Older names kept so existing imports still work. */
export const Simpan = Mubin;
export const Penny = Mubin;

export function AnimatedNumber({ value, className = '' }) {
    const spring = useSpring(0, { stiffness: 80, damping: 18 });
    const display = useTransform(spring, (v) => Math.round(v).toLocaleString('en-MY'));
    useEffect(() => { spring.set(value || 0); }, [value]);
    return <motion.span className={className}>{display}</motion.span>;
}

/** Toasts for flash messages, and confetti when the server says so. */
export function Flash() {
    const { flash, errors } = usePage().props;
    const [msg, setMsg] = useState(null);
    const lastCelebrate = useRef(null);
    useEffect(() => {
        const err = Object.values(errors || {})[0];
        const m = flash?.success ? { text: flash.success, kind: 'ok' } : err ? { text: err, kind: 'err' } : null;
        if (m) {
            setMsg(m);
            const t = setTimeout(() => setMsg(null), 4500);
            return () => clearTimeout(t);
        }
    }, [flash?.success, errors]);
    useEffect(() => {
        if (flash?.celebrate && lastCelebrate.current !== flash) {
            lastCelebrate.current = flash;
            celebrate();
        }
    }, [flash]);
    return (
        <AnimatePresence>
            {msg && (
                <motion.div initial={{ y: -80, opacity: 0 }} animate={{ y: 0, opacity: 1 }} exit={{ y: -80, opacity: 0 }}
                    className={`fixed left-1/2 top-4 z-50 w-[92%] max-w-md -translate-x-1/2 rounded-2xl px-5 py-4 font-bold shadow-soft ${msg.kind === 'ok' ? 'bg-brand-500 text-white' : 'bg-rose-500 text-white'}`}
                    onClick={() => setMsg(null)} role="status">
                    {msg.kind === 'ok' ? '🎉 ' : '⚠️ '}{msg.text}
                </motion.div>
            )}
        </AnimatePresence>
    );
}

export function PageIn({ children, className = '' }) {
    return (
        <motion.div className={className} initial={{ opacity: 0, y: 16 }} animate={{ opacity: 1, y: 0 }} transition={{ duration: 0.35 }}>
            {children}
        </motion.div>
    );
}

export function Pop({ children, delay = 0, className = '', ...rest }) {
    return (
        <motion.div className={className} initial={{ opacity: 0, scale: 0.9, y: 12 }} animate={{ opacity: 1, scale: 1, y: 0 }}
            transition={{ delay, type: 'spring', stiffness: 260, damping: 22 }} {...rest}>
            {children}
        </motion.div>
    );
}

export function Stat({ label, value, sub, emoji, tone = 'sky' }) {
    const tones = { sky: 'from-sky-400 to-sky-500', coin: 'from-amber-300 to-amber-500', brand: 'from-emerald-400 to-emerald-500', berry: 'from-pink-400 to-pink-500', grape: 'from-violet-400 to-violet-500' };
    return (
        <div className={`rounded-3xl bg-gradient-to-br ${tones[tone]} p-5 text-white shadow-soft`}>
            <div className="flex items-center justify-between">
                <span className="text-sm font-extrabold uppercase tracking-wide opacity-90">{label}</span>
                <span className="text-2xl">{emoji}</span>
            </div>
            <div className="mt-2 font-display text-3xl font-extrabold">{value}</div>
            {sub && <div className="text-sm font-semibold opacity-90">{sub}</div>}
        </div>
    );
}

export function Empty({ emoji = '🌱', children }) {
    return (
        <div className="rounded-2xl border-2 border-dashed border-slate-200 p-6 text-center text-slate-500">
            <div className="text-3xl">{emoji}</div>
            <div className="mt-1 font-semibold">{children}</div>
        </div>
    );
}

export function Modal({ open, onClose, title, children, wide = false }) {
    return (
        <AnimatePresence>
            {open && (
                <motion.div className="fixed inset-0 z-40 flex items-center justify-center bg-slate-900/40 p-4" initial={{ opacity: 0 }} animate={{ opacity: 1 }} exit={{ opacity: 0 }} onClick={onClose}>
                    <motion.div className={`card max-h-[92vh] w-full overflow-y-auto ${wide ? 'max-w-3xl' : 'max-w-lg'}`} initial={{ scale: 0.9, y: 20 }} animate={{ scale: 1, y: 0 }} exit={{ scale: 0.9, y: 20 }} onClick={(e) => e.stopPropagation()}>
                        <div className="mb-4 flex items-center justify-between">
                            <h3 className="text-2xl font-extrabold">{title}</h3>
                            <button onClick={onClose} className="text-2xl text-slate-400 hover:text-slate-600" aria-label="Close">×</button>
                        </div>
                        {children}
                    </motion.div>
                </motion.div>
            )}
        </AnimatePresence>
    );
}

export const statusChip = {
    cooling_off: ['⏳ Cooling-off', 'bg-amber-100 text-amber-700'],
    awaiting_parent: ['👀 Waiting for parent', 'bg-sky-100 text-sky-700'],
    approved: ['✅ Approved', 'bg-emerald-100 text-emerald-700'],
    fulfilled: ['🎉 Delivered', 'bg-violet-100 text-violet-700'],
    declined: ['↩️ Declined', 'bg-slate-100 text-slate-600'],
    cancelled: ['💪 Kept saving', 'bg-pink-100 text-pink-700'],
};

export function StatusChip({ status }) {
    const [label, cls] = statusChip[status] || [status, 'bg-slate-100'];
    return <span className={`chip ${cls}`}>{label}</span>;
}

export function Logo({ light = false }) {
    return (
        <span className={`flex items-center gap-2 font-display text-xl font-extrabold leading-none ${light ? 'text-white' : ''}`}>
            <img src="/images/brand/logo-badge.png" alt="" className="h-12 w-auto drop-shadow" />
            <span>
                <span className="block text-amber-400">MONEY</span>
                <span className={`block ${light ? 'text-white' : 'text-blue-900'}`}>SMART KIDS</span>
            </span>
        </span>
    );
}

/** Full wordmark with tagline, for dark backgrounds. */
export function Wordmark({ className = 'h-24' }) {
    return <img src="/images/brand/logo-wordmark.png" alt="Money Smart Kids: Building Financially Intelligent Kids." className={`w-auto ${className}`} />;
}
