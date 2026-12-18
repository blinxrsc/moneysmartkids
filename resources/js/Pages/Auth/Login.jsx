import { useState } from 'react';
import { Head, Link, useForm } from '@inertiajs/react';
import { AnimatePresence, motion } from 'framer-motion';
import { FloatingBg, Flash, Logo, Mubin } from '../../Components/ui';

const roles = [
    ['kid', '🎮', 'Children'],
    ['parent', '👨‍👩‍👧', 'Parents'],
    ['admin', '🛡️', 'Admin'],
];

export default function Login({ as }) {
    const [role, setRole] = useState(as === 'kid' ? 'kid' : as === 'admin' ? 'admin' : 'parent');
    const adult = useForm({ email: '', password: '', remember: true });
    const kid = useForm({ code: '' });

    return (
        <div className="min-h-screen">
            <Head title="Log in" />
            <FloatingBg />
            <Flash />
            <div className="relative z-10 mx-auto grid min-h-screen max-w-6xl items-center gap-10 px-5 py-10 md:grid-cols-2">
                <div className="hidden md:block">
                    <Link href={route('home')} className="btn-ghost btn-sm mb-8">← Back to adventure 🏠</Link>
                    <h1 className="text-6xl font-extrabold leading-tight">
                        <span className="text-sky-500">Welcome</span><br /><span className="text-amber-500">back, Saver!</span>
                    </h1>
                    <p className="mt-4 max-w-md rounded-2xl border-2 border-dashed border-sky-300 bg-white/70 p-4 text-lg font-bold text-sky-700">
                        Your money adventure is waiting! Log in to grow your Vault, finish quests and earn Bonus Points.
                    </p>
                    <Mubin size={220} className="mt-6" bubble="Let's grow your savings!" />
                </div>
                <motion.div initial={{ opacity: 0, y: 30 }} animate={{ opacity: 1, y: 0 }} className="card mx-auto w-full max-w-md">
                    <div className="mb-4 flex justify-center"><Logo /></div>
                    <p className="mb-4 text-center font-bold text-sky-600">Choose your character to continue!</p>
                    <div className="mb-6 grid grid-cols-3 gap-2 rounded-2xl bg-sky-50 p-2">
                        {roles.map(([key, emoji, label]) => (
                            <button key={key} onClick={() => setRole(key)}
                                className={`rounded-xl py-3 font-display font-bold transition ${role === key ? 'bg-sky-500 text-white shadow-pop' : 'text-slate-600 hover:bg-white'}`}>
                                <div className="text-2xl">{emoji}</div>{label}
                            </button>
                        ))}
                    </div>
                    <AnimatePresence mode="wait">
                        {role === 'kid' ? (
                            <motion.form key="kid" initial={{ opacity: 0, x: 20 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: -20 }}
                                onSubmit={(e) => { e.preventDefault(); kid.post(route('kid.login')); }}>
                                <label className="label" htmlFor="code">Your secret code</label>
                                <input id="code" className="input text-center font-display text-3xl font-extrabold uppercase tracking-[0.3em]" placeholder="ABC-123"
                                    value={kid.data.code} onChange={(e) => kid.setData('code', e.target.value)} autoComplete="off" />
                                {kid.errors.code && <p className="mt-2 font-bold text-rose-500">{kid.errors.code}</p>}
                                <p className="mt-2 text-sm text-slate-500">Ask your parent for the code on their dashboard.</p>
                                <button className="btn-coin mt-6 w-full" disabled={kid.processing}>Let's go! 🚀</button>
                            </motion.form>
                        ) : (
                            <motion.form key="adult" initial={{ opacity: 0, x: 20 }} animate={{ opacity: 1, x: 0 }} exit={{ opacity: 0, x: -20 }}
                                onSubmit={(e) => { e.preventDefault(); adult.post('/login'); }}>
                                <label className="label" htmlFor="email">Email address</label>
                                <input id="email" type="email" className="input" placeholder={role === 'admin' ? 'admin@moneysmartkids.com' : 'parent@example.com'}
                                    value={adult.data.email} onChange={(e) => adult.setData('email', e.target.value)} autoComplete="email" />
                                <label className="label mt-4" htmlFor="password">Password</label>
                                <input id="password" type="password" className="input" value={adult.data.password}
                                    onChange={(e) => adult.setData('password', e.target.value)} autoComplete="current-password" />
                                {adult.errors.email && <p className="mt-2 font-bold text-rose-500">{adult.errors.email}</p>}
                                <button className="btn-sky mt-6 w-full" disabled={adult.processing}>Log in</button>
                                {role === 'parent' && (
                                    <p className="mt-4 text-center text-slate-600">New here? <Link href={route('register')} className="font-bold text-brand-600">Create a parent account 🎉</Link></p>
                                )}
                            </motion.form>
                        )}
                    </AnimatePresence>
                </motion.div>
            </div>
        </div>
    );
}
