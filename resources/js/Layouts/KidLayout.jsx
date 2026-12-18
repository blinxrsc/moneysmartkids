import { Head, Link, router, usePage } from '@inertiajs/react';
import { motion } from 'framer-motion';
import { AnimatedNumber, FloatingBg, Flash } from '../Components/ui';

const tabs = [
    ['kid.home', '🗺️', 'Adventure'],
    ['kid.wallet', '👛', 'My Wallet'],
    ['kid.rewards', '🎁', 'Rewards'],
];

export default function KidLayout({ title, children }) {
    const { kid, auth } = usePage().props;
    return (
        <div className="min-h-screen pb-28 sm:pb-10">
            <Head title={title} />
            <FloatingBg />
            <Flash />
            <header className="sticky top-0 z-30 border-b-4 border-amber-200 bg-white/90 backdrop-blur">
                <div className="mx-auto flex max-w-6xl items-center justify-between gap-3 px-4 py-3">
                    <Link href={route('kid.home')} className="flex items-center gap-3">
                        <motion.span whileHover={{ rotate: 15, scale: 1.1 }} className="grid h-14 w-14 place-items-center rounded-2xl bg-gradient-to-br from-amber-200 to-pink-200 text-4xl shadow-pop">{kid?.avatar}</motion.span>
                        <span>
                            <span className="block font-display text-xl font-extrabold leading-tight">Hi, {kid?.name}!</span>
                            <span className="text-sm font-bold text-slate-500">Level {kid?.level} · 🔥 {kid?.streak_days} day streak</span>
                        </span>
                    </Link>
                    <nav className="hidden gap-2 sm:flex">
                        {tabs.map(([name, emoji, label]) => (
                            <Link key={name} href={route(name)} className={`rounded-2xl px-4 py-2 font-display text-lg font-bold ${route().current(name) ? 'bg-sky-500 text-white shadow-pop' : 'text-slate-600 hover:bg-sky-50'}`}>
                                {emoji} {label}
                            </Link>
                        ))}
                    </nav>
                    <div className="flex items-center gap-2">
                        <Link href={route('kid.wallet')} className="flex items-center gap-2 rounded-2xl bg-gradient-to-r from-amber-300 to-amber-400 px-4 py-2 font-display text-lg font-extrabold text-amber-900 shadow-pop">
                            🪙 <AnimatedNumber value={kid?.total_points} />
                        </Link>
                        <button onClick={() => router.post(route('kid.logout'))} className="rounded-xl px-2 py-2 text-xl hover:bg-slate-100" title={auth.user ? 'Back to parent' : 'Log out'}>🚪</button>
                    </div>
                </div>
            </header>
            <main className="relative z-10 mx-auto max-w-6xl px-4 py-6">{children}</main>
            <nav className="fixed inset-x-0 bottom-0 z-30 grid grid-cols-3 gap-1 border-t-4 border-amber-200 bg-white p-2 sm:hidden">
                {tabs.map(([name, emoji, label]) => (
                    <Link key={name} href={route(name)} className={`flex flex-col items-center rounded-2xl py-2 font-display text-sm font-bold ${route().current(name) ? 'bg-sky-500 text-white' : 'text-slate-600'}`}>
                        <span className="text-2xl">{emoji}</span>{label}
                    </Link>
                ))}
            </nav>
        </div>
    );
}
