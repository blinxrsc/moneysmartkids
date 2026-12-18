import { Link, router } from '@inertiajs/react';
import { motion } from 'framer-motion';
import KidLayout from '../../Layouts/KidLayout';
import { Mubin } from '../../Components/ui';

const bg = { coin: 'from-amber-300 to-amber-400', sky2: 'from-sky-300 to-sky-400', berry: 'from-pink-300 to-pink-400', grape: 'from-violet-300 to-violet-400', brand: 'from-emerald-300 to-emerald-400' };

export default function Home({ tiers, myTier, modules, chores }) {
    const order = [myTier, ...Object.keys(tiers).filter((t) => t !== myTier)];
    const done = modules.filter((m) => m.status === 'done').length;

    return (
        <KidLayout title="Adventure map">
            <div className="mb-8 flex flex-col items-center gap-4 rounded-[2rem] bg-gradient-to-r from-sky-400 via-emerald-400 to-amber-300 p-6 text-white shadow-soft sm:flex-row">
                <Mubin size={140} />
                <div className="flex-1 text-center sm:text-left">
                    <h1 className="text-3xl font-extrabold drop-shadow sm:text-4xl">Your money adventure with Mubin!</h1>
                    <p className="text-lg font-bold">Finish a module to earn Bonus Points. Save them in your Vault to watch them grow 🌱</p>
                    <div className="mt-3 h-4 overflow-hidden rounded-full bg-white/40">
                        <motion.div className="h-full rounded-full bg-white" initial={{ width: 0 }} animate={{ width: `${(done / modules.length) * 100}%` }} transition={{ duration: 1 }} />
                    </div>
                    <div className="mt-1 text-sm font-extrabold">{done} of {modules.length} adventures complete</div>
                </div>
            </div>

            {chores.length > 0 && (
                <section className="mb-8 rounded-3xl bg-white p-5 shadow-soft">
                    <h2 className="mb-3 text-2xl font-extrabold">🧹 Chores from your parent</h2>
                    <div className="flex flex-wrap gap-3">
                        {chores.map((c) => (
                            <div key={c.id} className="flex items-center gap-3 rounded-2xl bg-amber-50 px-4 py-2">
                                <span className="font-bold">{c.title} · <span className="text-amber-600">+{c.bonus_points} BP</span></span>
                                {c.status === 'open' ? <button className="btn-primary btn-sm" onClick={() => router.post(route('kid.chores.done', c.id))}>I did it!</button>
                                    : <span className="chip bg-sky-100 text-sky-700">⏳ Parent checking</span>}
                            </div>
                        ))}
                    </div>
                </section>
            )}

            {order.map((tier) => (
                <section key={tier} className="mb-10">
                    <h2 className="mb-4 flex items-center gap-2 text-2xl font-extrabold">
                        <span className="text-3xl">{tiers[tier].emoji}</span>{tiers[tier].name}
                        <span className="chip bg-white text-slate-500">ages {tiers[tier].ages}</span>
                        {tier === myTier && <span className="chip bg-amber-300 text-amber-900">⭐ Your level</span>}
                    </h2>
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {modules.filter((m) => m.tier === tier).map((m, i) => (
                            <motion.div key={m.id} initial={{ opacity: 0, y: 30 }} animate={{ opacity: 1, y: 0 }} transition={{ delay: i * 0.08 }} whileHover={{ y: -6, rotate: -1 }}>
                                <Link href={route('kid.module', m.slug)} className={`relative block overflow-hidden rounded-[2rem] bg-gradient-to-br ${bg[m.color] || bg.brand} p-5 shadow-soft`}>
                                    {m.status === 'done' && <span className="absolute right-4 top-4 rounded-full bg-white px-3 py-1 text-sm font-extrabold text-emerald-600">✅ Done</span>}
                                    {m.status === 'started' && <span className="absolute right-4 top-4 rounded-full bg-white px-3 py-1 text-sm font-extrabold text-sky-600">▶ Continue</span>}
                                    <motion.div className="mb-3 inline-block text-6xl leading-none" animate={{ rotate: [0, -8, 8, 0] }} transition={{ duration: 3, repeat: Infinity, delay: i * 0.4 }}>{m.emoji}</motion.div>
                                    <div className="mt-2 text-sm font-extrabold uppercase text-white/90">Module {m.number}</div>
                                    <div className="font-display text-2xl font-extrabold text-white drop-shadow">{m.title}</div>
                                    <p className="mt-1 line-clamp-2 font-semibold text-white/95">{m.summary}</p>
                                    <div className="mt-3 inline-flex items-center gap-1 rounded-full bg-white/90 px-3 py-1 font-display font-extrabold text-amber-600">🪙 +{m.bonus_points} BP</div>
                                </Link>
                            </motion.div>
                        ))}
                    </div>
                </section>
            ))}
        </KidLayout>
    );
}
