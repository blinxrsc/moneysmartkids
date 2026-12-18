import { Link } from '@inertiajs/react';
import { motion } from 'framer-motion';
import PublicLayout from '../Layouts/PublicLayout';
import { Mubin, Pop } from '../Components/ui';

const tierNames = { little: '🐣 Little Savers · 5–7', smart: '🛒 Smart Spenders · 8–10', young: '📈 Young Investors · 11–13' };
const colors = { coin: 'from-amber-200 to-amber-300', sky2: 'from-sky-200 to-sky-300', berry: 'from-pink-200 to-pink-300', grape: 'from-violet-200 to-violet-300', brand: 'from-emerald-200 to-emerald-300' };

export default function Welcome({ modules }) {
    return (
        <PublicLayout title="Learn to save & invest">
            <section className="grid items-center gap-10 py-8 md:grid-cols-2 md:py-16">
                <div>
                    <motion.div initial={{ opacity: 0, x: -20 }} animate={{ opacity: 1, x: 0 }} className="chip mb-4 bg-amber-100 text-amber-700">🌟 For kids aged 5–13</motion.div>
                    <motion.h1 initial={{ opacity: 0, y: 20 }} animate={{ opacity: 1, y: 0 }} transition={{ delay: 0.1 }}
                        className="text-5xl font-extrabold leading-[1.05] md:text-6xl">
                        <span className="text-sky-500">Play.</span> <span className="text-brand-500">Save.</span> <span className="text-amber-500">Grow!</span>
                    </motion.h1>
                    <motion.p initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={{ delay: 0.25 }} className="mt-5 text-lg text-slate-600">
                        9 fun game modules teach kids to save, budget and invest. Every module earns <b>Bonus Points</b> that grow in a Savings Vault —
                        and can become <b>real cash, gold or rewards</b> with a parent's approval.
                    </motion.p>
                    <motion.div initial={{ opacity: 0 }} animate={{ opacity: 1 }} transition={{ delay: 0.4 }} className="mt-8 flex flex-wrap gap-3">
                        <Link href={route('register')} className="btn-primary">Start free trial 🚀</Link>
                        <Link href={route('login', { as: 'kid' })} className="btn-coin">I have a kid code 🎮</Link>
                    </motion.div>
                </div>
                <div className="relative grid place-items-center">
                    <div className="absolute h-72 w-72 rounded-full bg-gradient-to-br from-amber-200 via-pink-200 to-sky-200 blur-2xl" />
                    <Mubin size={340} bubble="Hi, I'm Mubin! 👋" />
                    {['🪙', '💎', '🌱'].map((e, i) => (
                        <motion.span key={e} className="absolute text-5xl" style={{ left: `${[10, 78, 70][i]}%`, top: `${[20, 15, 75][i]}%` }}
                            animate={{ y: [0, -12, 0] }} transition={{ duration: 2.5 + i, repeat: Infinity }}>{e}</motion.span>
                    ))}
                </div>
            </section>

            <section className="py-10">
                <h2 className="text-center text-4xl font-extrabold">How it works</h2>
                <div className="mt-8 grid gap-5 md:grid-cols-4">
                    {[['👨‍👩‍👧', 'Parent subscribes', 'Start a free trial, then pick a family plan.'],
                      ['🎮', 'Kids play & learn', 'Story, game, quiz and a home mission in every module.'],
                      ['🏦', 'Points grow', 'Bonus Points earn interest in the Savings Vault.'],
                      ['🎁', 'Redeem with you', 'Cash, gold or vouchers — only with your approval.']].map(([e, t, d], i) => (
                        <Pop key={t} delay={i * 0.1} className="card text-center">
                            <div className="text-5xl">{e}</div>
                            <div className="mt-2 font-display text-xl font-extrabold">{t}</div>
                            <p className="mt-1 text-slate-600">{d}</p>
                        </Pop>
                    ))}
                </div>
            </section>

            <section className="py-10">
                <h2 className="text-center text-4xl font-extrabold">9 adventures</h2>
                <div className="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    {modules.map((m, i) => (
                        <Pop key={m.number} delay={i * 0.05} className={`rounded-3xl bg-gradient-to-br ${colors[m.color] || colors.brand} p-5 shadow-soft`}>
                            <div className="flex items-center gap-3">
                                <span className="grid h-14 w-14 place-items-center rounded-2xl bg-white/80 text-3xl">{m.emoji}</span>
                                <div>
                                    <div className="text-xs font-extrabold uppercase text-slate-600">Module {m.number} · {tierNames[m.tier]}</div>
                                    <div className="font-display text-xl font-extrabold">{m.title}</div>
                                </div>
                            </div>
                            <p className="mt-3 text-slate-700">{m.summary}</p>
                        </Pop>
                    ))}
                </div>
            </section>
        </PublicLayout>
    );
}
