import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { motion } from 'framer-motion';
import KidLayout from '../../Layouts/KidLayout';
import { AnimatedNumber, date, Empty, Modal } from '../../Components/ui';

function Bucket({ emoji, label, value, sub, tone, children }) {
    return (
        <motion.div whileHover={{ y: -4 }} className={`rounded-[2rem] bg-gradient-to-br ${tone} p-5 text-white shadow-soft`}>
            <div className="flex items-center justify-between"><span className="font-display text-xl font-extrabold">{label}</span><span className="text-4xl">{emoji}</span></div>
            <div className="font-display text-5xl font-extrabold drop-shadow"><AnimatedNumber value={value} /></div>
            <div className="text-sm font-bold opacity-90">{sub}</div>
            {children}
        </motion.div>
    );
}

export default function Wallet({ balances, pointsPerRm, interest, lock, gold, locks, transactions, avatars }) {
    const [moving, setMoving] = useState(null); // 'save' | 'take'
    const [locking, setLocking] = useState(false);
    const move = useForm({ amount: '' });
    const goal = useForm({ goal: '', amount: '' });
    const from = moving === 'save' ? 'pocket' : 'vault';
    const max = balances[from];

    return (
        <KidLayout title="My Wallet">
            <h1 className="mb-1 text-4xl font-extrabold">My Wallet 👛</h1>
            <p className="mb-6 text-lg font-semibold text-slate-600">{pointsPerRm} BP = RM1. Points in the Vault grow by {interest.percent}% every week!</p>

            <div className="grid gap-5 md:grid-cols-3">
                <Bucket emoji="👛" label="Pocket" value={balances.pocket} sub="New points land here. Spend or save!" tone="from-sky-400 to-sky-500">
                    <button className="btn-ghost btn-sm mt-4 w-full" disabled={!balances.pocket} onClick={() => setMoving('save')}>Save to Vault ➡</button>
                </Bucket>
                <Bucket emoji="🏦" label="Savings Vault" value={balances.vault} sub={`+${interest.percent}% a week (up to ${interest.cap} BP)`} tone="from-emerald-400 to-emerald-500">
                    <div className="mt-4 grid grid-cols-2 gap-2">
                        <button className="btn-ghost btn-sm" disabled={!balances.vault} onClick={() => setLocking(true)}>🔒 Lock goal</button>
                        <button className="btn-ghost btn-sm" disabled={!balances.vault} onClick={() => setMoving('take')}>⬅ Take out</button>
                    </div>
                </Bucket>
                <Bucket emoji="🔒" label="Goal locks" value={balances.locked} sub={`Keep it ${lock.weeks} weeks → +${lock.bonus}% bonus`} tone="from-violet-400 to-violet-500" />
            </div>

            {balances.held > 0 && <p className="mt-4 rounded-2xl bg-amber-50 p-3 text-center font-bold text-amber-700">🎁 {balances.held} BP are waiting for a reward request.</p>}

            {gold && (
                <motion.div initial={{ opacity: 0 }} animate={{ opacity: 1 }} className="mt-6 flex flex-wrap items-center gap-4 rounded-[2rem] bg-gradient-to-r from-amber-200 via-yellow-200 to-amber-300 p-5 shadow-soft">
                    <motion.span className="text-6xl" animate={{ rotateY: [0, 180, 360] }} transition={{ duration: 4, repeat: Infinity }}>🪙</motion.span>
                    <div className="flex-1">
                        <div className="font-display text-2xl font-extrabold text-amber-900">Gold Jar</div>
                        <div className="font-semibold text-amber-800">Your saved points would buy about <b>{gold.grams} g</b> of gold today (RM{gold.rm_per_gram.toFixed(2)} per gram). Gold prices go up and down!</div>
                    </div>
                </motion.div>
            )}

            <section className="mt-8 rounded-3xl bg-white p-5 shadow-soft">
                <h2 className="mb-3 text-2xl font-extrabold">🎯 My goals</h2>
                {locks.length === 0 ? <Empty emoji="🔒">Lock some Vault points for a goal to earn a bonus!</Empty> : (
                    <div className="grid gap-3 sm:grid-cols-2">
                        {locks.map((l) => {
                            const total = new Date(l.unlocks_at) - new Date(l.created_at);
                            const pct = l.status === 'locked' ? Math.min(100, ((Date.now() - new Date(l.created_at)) / total) * 100) : 100;
                            return (
                                <div key={l.id} className="rounded-2xl bg-violet-50 p-4">
                                    <div className="flex justify-between font-bold"><span>{l.goal}</span><span>{l.amount} BP</span></div>
                                    <div className="mt-2 h-3 overflow-hidden rounded-full bg-white"><motion.div className="h-full bg-violet-400" initial={{ width: 0 }} animate={{ width: `${pct}%` }} /></div>
                                    <div className="mt-2 flex items-center justify-between text-sm font-semibold text-slate-600">
                                        {l.status === 'locked' ? <span>Unlocks {date(l.unlocks_at)}</span> : l.status === 'matured' ? <span className="text-emerald-600">🎉 Done! +{l.bonus_paid} BP bonus</span> : <span>Unlocked early</span>}
                                        {l.status === 'locked' && <button className="text-rose-500" onClick={() => router.post(route('kid.wallet.break', l.id))}>Unlock early (no bonus)</button>}
                                    </div>
                                </div>
                            );
                        })}
                    </div>
                )}
            </section>

            <section className="mt-6 rounded-3xl bg-white p-5 shadow-soft">
                <h2 className="mb-1 text-2xl font-extrabold">🛍️ Avatar shop</h2>
                <p className="mb-3 text-slate-600">Spend Pocket points on a new look — or save them to grow. Your choice!</p>
                <div className="grid grid-cols-4 gap-3 sm:grid-cols-6 lg:grid-cols-12">
                    {avatars.map((a) => (
                        <motion.button key={a.emoji} whileHover={{ scale: 1.1 }} whileTap={{ scale: 0.9 }} disabled={!a.owned && balances.pocket < a.price}
                            onClick={() => router.post(route('kid.wallet.avatar'), { emoji: a.emoji }, { preserveScroll: true })}
                            className="rounded-2xl bg-slate-50 p-2 text-center disabled:opacity-40">
                            <div className="text-4xl">{a.emoji}</div>
                            <div className="text-xs font-extrabold text-amber-600">{a.owned ? 'Use' : `${a.price} BP`}</div>
                        </motion.button>
                    ))}
                </div>
            </section>

            <section className="mt-6 rounded-3xl bg-white p-5 shadow-soft">
                <h2 className="mb-3 text-2xl font-extrabold">📜 History</h2>
                {transactions.length === 0 ? <Empty>No points yet. Go play a module!</Empty> : (
                    <ul className="divide-y">
                        {transactions.map((t, i) => (
                            <li key={i} className="flex items-center justify-between py-2">
                                <span className="font-semibold">{t.description} <span className="text-xs uppercase text-slate-400">{t.bucket}</span></span>
                                <span className={`font-display text-lg font-extrabold ${t.amount > 0 ? 'text-emerald-600' : 'text-rose-500'}`}>{t.amount > 0 ? '+' : ''}{t.amount}</span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <Modal open={!!moving} onClose={() => setMoving(null)} title={moving === 'save' ? 'Save to Vault 🏦' : 'Take out of Vault'}>
                <form onSubmit={(e) => { e.preventDefault(); move.transform((d) => ({ ...d, from, to: from === 'pocket' ? 'vault' : 'pocket' })); move.post(route('kid.wallet.transfer'), { onSuccess: () => { move.reset(); setMoving(null); } }); }}>
                    <label className="label">How many points? (you have {max})</label>
                    <input type="number" min="1" max={max} className="input font-display text-2xl font-extrabold" value={move.data.amount} onChange={(e) => move.setData('amount', e.target.value)} />
                    <div className="mt-2 flex gap-2">{[0.25, 0.5, 1].map((f) => <button type="button" key={f} className="btn-ghost btn-sm" onClick={() => move.setData('amount', Math.floor(max * f))}>{f === 1 ? 'All' : `${f * 100}%`}</button>)}</div>
                    {move.errors.amount && <p className="mt-2 font-bold text-rose-500">{move.errors.amount}</p>}
                    {moving === 'take' && <p className="mt-3 text-sm text-slate-500">Points in the Pocket don't earn interest. Are you sure? 🤔</p>}
                    <button className="btn-primary mt-5 w-full">{moving === 'save' ? 'Save it! 🌱' : 'Move to Pocket'}</button>
                </form>
            </Modal>

            <Modal open={locking} onClose={() => setLocking(false)} title="Lock points for a goal 🔒">
                <form onSubmit={(e) => { e.preventDefault(); goal.post(route('kid.wallet.lock'), { onSuccess: () => { goal.reset(); setLocking(false); } }); }}>
                    <label className="label">What are you saving for?</label>
                    <input className="input" placeholder="e.g. New bicycle 🚲" value={goal.data.goal} onChange={(e) => goal.setData('goal', e.target.value)} />
                    <label className="label mt-4">Points to lock (Vault has {balances.vault})</label>
                    <input type="number" min="1" max={balances.vault} className="input" value={goal.data.amount} onChange={(e) => goal.setData('amount', e.target.value)} />
                    {(goal.errors.amount || goal.errors.goal) && <p className="mt-2 font-bold text-rose-500">{goal.errors.amount || goal.errors.goal}</p>}
                    <p className="mt-3 rounded-2xl bg-violet-50 p-3 text-sm font-semibold text-violet-700">Keep it locked for {lock.weeks} weeks and get +{lock.bonus}% extra! Unlock early and there's no bonus.</p>
                    <button className="btn-primary mt-5 w-full">Lock it! 🔒</button>
                </form>
            </Modal>
        </KidLayout>
    );
}
