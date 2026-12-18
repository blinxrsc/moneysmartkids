import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { motion } from 'framer-motion';
import KidLayout from '../../Layouts/KidLayout';
import { date, Empty, Modal, Mubin, StatusChip } from '../../Components/ui';

export default function Rewards({ balances, threshold, pointsPerRm, coolingDays, cancelBonus, types, goldPrice, charities, vouchers, history }) {
    const [pick, setPick] = useState(null);
    const form = useForm({ reward_type: '', points: '', choice: '' });
    const unlocked = balances.vault >= threshold;
    const pct = Math.min(100, (balances.vault / threshold) * 100);
    const open = (t) => { form.setData({ reward_type: t.key, points: t.min, choice: '' }); setPick(t); };
    const rmValue = (Number(form.data.points) || 0) / pointsPerRm;

    return (
        <KidLayout title="Rewards">
            <h1 className="mb-1 text-4xl font-extrabold">Rewards 🎁</h1>
            <p className="mb-6 text-lg font-semibold text-slate-600">Turn your saved Vault points into something real — with your parent's OK.</p>

            {!unlocked ? (
                <div className="flex flex-col items-center gap-4 rounded-[2rem] bg-white p-6 text-center shadow-soft sm:flex-row sm:text-left">
                    <Mubin size={140} mood="wow" />
                    <div className="flex-1">
                        <div className="font-display text-2xl font-extrabold">Save {threshold} BP in your Vault to unlock rewards!</div>
                        <div className="mt-3 h-5 overflow-hidden rounded-full bg-slate-100"><motion.div className="h-full rounded-full bg-gradient-to-r from-emerald-400 to-amber-400" initial={{ width: 0 }} animate={{ width: `${pct}%` }} transition={{ duration: 1 }} /></div>
                        <div className="mt-1 font-bold text-slate-600">{balances.vault} / {threshold} BP — {threshold - balances.vault} to go!</div>
                    </div>
                </div>
            ) : (
                <div className="rounded-[2rem] bg-gradient-to-r from-emerald-400 to-sky-400 p-5 text-center font-display text-2xl font-extrabold text-white shadow-soft">🔓 Rewards unlocked! Vault: {balances.vault} BP</div>
            )}

            <div className="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                {types.map((t, i) => {
                    const can = unlocked && balances.vault >= t.min && (t.key !== 'gold' || goldPrice);
                    return (
                        <motion.button key={t.key} initial={{ opacity: 0, y: 20 }} animate={{ opacity: 1, y: 0 }} transition={{ delay: i * 0.08 }} whileHover={can ? { y: -6 } : {}}
                            disabled={!can} onClick={() => open(t)} className="rounded-[2rem] bg-white p-5 text-center shadow-soft disabled:opacity-50">
                            <div className="text-6xl">{t.emoji}</div>
                            <div className="mt-2 font-display text-2xl font-extrabold">{t.label}</div>
                            <div className="text-sm text-slate-600">{t.desc}</div>
                            <div className="chip mt-3 bg-amber-100 text-amber-700">from {t.min} BP</div>
                        </motion.button>
                    );
                })}
            </div>

            <div className="mt-6 grid gap-3 rounded-3xl bg-white/80 p-5 font-semibold text-slate-600 sm:grid-cols-3">
                <div>⏳ <b>{coolingDays}-day cooling-off.</b> Think it over — you can cancel anytime before your parent approves.</div>
                <div>💪 <b>Change your mind?</b> Cancel and get your points back plus a {cancelBonus}% "kept saving" bonus.</div>
                <div>👨‍👩‍👧 <b>Parent approves.</b> Nothing is paid without your parent saying yes.</div>
            </div>

            <section className="mt-8 rounded-3xl bg-white p-5 shadow-soft">
                <h2 className="mb-3 text-2xl font-extrabold">My requests</h2>
                {history.length === 0 ? <Empty emoji="🎁">No requests yet.</Empty> : (
                    <ul className="space-y-3">
                        {history.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 p-3">
                                <span className="text-4xl">{r.reward.emoji}</span>
                                <div className="flex-1">
                                    <div className="font-bold">{r.reward.label}{r.choice ? ` · ${r.choice}` : ''} — {r.points} BP (RM{r.rm_value.toFixed(2)}){r.gold_grams ? ` = ${r.gold_grams} g gold` : ''}</div>
                                    <div className="text-sm text-slate-500">Asked {date(r.created_at)}{r.status === 'cooling_off' ? ` · parent can approve from ${date(r.cooling_ends_at)}` : ''}</div>
                                </div>
                                <StatusChip status={r.status} />
                                {['cooling_off', 'awaiting_parent'].includes(r.status) && (
                                    <button className="btn-ghost btn-sm" onClick={() => router.post(route('kid.rewards.cancel', r.id))}>Keep saving instead 💪</button>
                                )}
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <Modal open={!!pick} onClose={() => setPick(null)} title={pick ? `${pick.emoji} ${pick.label}` : ''}>
                {pick && (
                    <form onSubmit={(e) => { e.preventDefault(); form.post(route('kid.rewards.store'), { onSuccess: () => setPick(null) }); }}>
                        <label className="label">How many points? ({pick.min}–{balances.vault})</label>
                        <input type="range" min={pick.min} max={balances.vault} step="50" value={form.data.points} onChange={(e) => form.setData('points', Number(e.target.value))} className="w-full accent-amber-500" />
                        <div className="my-3 text-center">
                            <div className="font-display text-4xl font-extrabold">{form.data.points} BP</div>
                            <div className="font-bold text-emerald-600">= RM{rmValue.toFixed(2)}{pick.key === 'gold' && goldPrice ? ` ≈ ${(rmValue / goldPrice).toFixed(3)} g of gold today` : ''}</div>
                        </div>
                        {pick.key === 'voucher' && (
                            <select className="input" value={form.data.choice} onChange={(e) => form.setData('choice', e.target.value)} required>
                                <option value="">Choose a voucher…</option>{vouchers.map((v) => <option key={v}>{v}</option>)}
                            </select>
                        )}
                        {pick.key === 'donate' && (
                            <select className="input" value={form.data.choice} onChange={(e) => form.setData('choice', e.target.value)} required>
                                <option value="">Choose a charity…</option>{charities.map((v) => <option key={v}>{v}</option>)}
                            </select>
                        )}
                        {form.errors.points && <p className="mt-2 font-bold text-rose-500">{form.errors.points}</p>}
                        <p className="mt-3 rounded-2xl bg-amber-50 p-3 text-sm font-semibold text-amber-800">After you ask, there's a {coolingDays}-day wait. Then your parent decides. Points left in your Vault keep growing!</p>
                        <button className="btn-coin mt-4 w-full" disabled={form.processing}>Send request 📨</button>
                    </form>
                )}
            </Modal>
        </KidLayout>
    );
}
