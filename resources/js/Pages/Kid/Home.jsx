import { Link, router } from '@inertiajs/react';
import { classTime, JoinButton } from '../../Components/LiveClassCard';
import { motion } from 'framer-motion';
import KidLayout from '../../Layouts/KidLayout';
import { Mubin } from '../../Components/ui';

const bg = { coin: 'from-amber-300 to-amber-400', sky2: 'from-sky-300 to-sky-400', berry: 'from-pink-300 to-pink-400', grape: 'from-violet-300 to-violet-400', brand: 'from-emerald-300 to-emerald-400' };

const shortDate = (d) => new Date(d + 'T00:00:00').toLocaleDateString('en-MY', { day: 'numeric', month: 'short' });

function ModuleCard({ entry, i }) {
    const m = entry.module;
    const locked = entry.status === 'upcoming' || entry.status === 'held';
    const card = (
        <div className={`relative block h-full overflow-hidden rounded-[2rem] bg-gradient-to-br ${locked ? 'from-slate-200 to-slate-300' : bg[m.color] || bg.brand} p-5 shadow-soft`}>
            {m.status === 'done' && <span className="absolute right-4 top-4 rounded-full bg-white px-3 py-1 text-sm font-extrabold text-emerald-600">✅ Done</span>}
            {!locked && m.status === 'started' && <span className="absolute right-4 top-4 rounded-full bg-white px-3 py-1 text-sm font-extrabold text-sky-600">▶ Continue</span>}
            {entry.status === 'current' && m.status !== 'done' && <span className="absolute right-4 top-4 rounded-full bg-amber-300 px-3 py-1 text-sm font-extrabold text-amber-900">⭐ This month</span>}
            {locked && <span className="absolute right-4 top-4 rounded-full bg-white/80 px-3 py-1 text-sm font-extrabold text-slate-600">🔒 {entry.status === 'held' ? 'Soon' : shortDate(entry.starts_on)}</span>}
            <motion.div className={`mb-3 inline-block text-6xl leading-none ${locked ? 'grayscale' : ''}`} animate={locked ? {} : { rotate: [0, -8, 8, 0] }} transition={{ duration: 3, repeat: Infinity, delay: i * 0.4 }}>{m.emoji}</motion.div>
            <div className={`mt-2 text-sm font-extrabold uppercase ${locked ? 'text-slate-500' : 'text-white/90'}`}>Month {entry.sequence}{entry.current_week ? ` · Week ${entry.current_week}` : ''}</div>
            <div className={`font-display text-2xl font-extrabold ${locked ? 'text-slate-600' : 'text-white drop-shadow'}`}>{m.title}</div>
            <p className={`mt-1 line-clamp-2 font-semibold ${locked ? 'text-slate-500' : 'text-white/95'}`}>{m.summary}</p>
            <div className="mt-3 inline-flex items-center gap-1 rounded-full bg-white/90 px-3 py-1 font-display font-extrabold text-amber-600">🪙 +{m.bonus_points} BP</div>
        </div>
    );
    return (
        <motion.div initial={{ opacity: 0, y: 30 }} animate={{ opacity: 1, y: 0 }} transition={{ delay: i * 0.06 }} whileHover={locked ? {} : { y: -6, rotate: -1 }}>
            {locked ? <div className="cursor-not-allowed" title={`Opens ${shortDate(entry.starts_on)}`}>{card}</div> : <Link href={route('kid.module', m.slug)}>{card}</Link>}
        </motion.div>
    );
}

export default function Home({ tiers, myTier, journey, earlier, chores, homeActions = [], liveClasses = [] }) {
    const done = journey.filter((e) => e.module.status === 'done').length;
    const tier = tiers[myTier];
    const now = journey.find((e) => e.status === 'current');

    return (
        <KidLayout title="Adventure map">
            <div className="mb-8 flex flex-col items-center gap-4 rounded-[2rem] bg-gradient-to-r from-sky-400 via-emerald-400 to-amber-300 p-6 text-white shadow-soft sm:flex-row">
                <Mubin size={140} />
                <div className="flex-1 text-center sm:text-left">
                    <h1 className="text-3xl font-extrabold drop-shadow sm:text-4xl">Your money adventure with Mubin!</h1>
                    <p className="text-lg font-bold">{now ? `This month: ${now.module.emoji} ${now.module.title}. ` : ''}A new adventure opens every month. Finish each one to earn Bonus Points 🌱</p>
                    <div className="mt-3 h-4 overflow-hidden rounded-full bg-white/40">
                        <motion.div className="h-full rounded-full bg-white" initial={{ width: 0 }} animate={{ width: `${journey.length ? (done / journey.length) * 100 : 0}%` }} transition={{ duration: 1 }} />
                    </div>
                    <div className="mt-1 text-sm font-extrabold">{done} of {journey.length} adventures complete</div>
                </div>
            </div>

            {liveClasses.map((lc) => (
                <section key={lc.id} className="mb-6 rounded-3xl bg-gradient-to-r from-violet-200 to-sky-200 p-5 shadow-soft">
                    <div className="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div className="text-sm font-extrabold uppercase text-violet-700">💬 Live class with your teacher</div>
                            <div className="font-display text-2xl font-extrabold">{lc.module?.emoji} {lc.title}</div>
                            <div className="font-bold text-slate-700">{classTime(lc.starts_at)}</div>
                        </div>
                        <JoinButton s={lc} big />
                    </div>
                </section>
            ))}

            {homeActions.length > 0 && (
                <section className="mb-8 rounded-3xl bg-white p-5 shadow-soft">
                    <h2 className="mb-3 text-2xl font-extrabold">🏠 To do at home</h2>
                    <div className="flex flex-wrap gap-3">
                        {homeActions.map((a) => (
                            <Link key={a.id} href={route('kid.module', a.slug)} className={`flex items-center gap-3 rounded-2xl px-4 py-2 font-bold ${a.overdue ? 'bg-rose-50' : 'bg-amber-50'}`}>
                                <span>{a.module?.emoji} {a.title}</span>
                                <span className="chip bg-white text-slate-600">{a.status === 'submitted' || a.status === 'parent_verified' ? '⏳ Being checked' : a.overdue ? '⏰ Late' : a.due_on ? `by ${shortDate(a.due_on)}` : a.status_label}</span>
                            </Link>
                        ))}
                    </div>
                </section>
            )}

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

            <section className="mb-10">
                <h2 className="mb-4 flex items-center gap-2 text-2xl font-extrabold">
                    <span className="text-3xl">{tier?.emoji}</span>{tier?.name} journey
                    <span className="chip bg-white text-slate-500">ages {tier?.ages}</span>
                </h2>
                {journey.length === 0 ? (
                    <div className="rounded-3xl bg-white p-8 text-center text-lg font-bold text-slate-500 shadow-soft">Your first adventure is on its way! 🚀</div>
                ) : (
                    <div className="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                        {journey.map((e, i) => <ModuleCard key={e.module.id} entry={e} i={i} />)}
                    </div>
                )}
            </section>

            {earlier.length > 0 && (
                <section className="mb-10">
                    <h2 className="mb-3 text-xl font-extrabold">🏅 Adventures you finished before</h2>
                    <div className="flex flex-wrap gap-3">
                        {earlier.map((m) => <Link key={m.id} href={route('kid.module', m.slug)} className="chip bg-white px-4 py-2 text-base text-slate-700 shadow-soft">{m.emoji} {m.title}</Link>)}
                    </div>
                </section>
            )}
        </KidLayout>
    );
}
