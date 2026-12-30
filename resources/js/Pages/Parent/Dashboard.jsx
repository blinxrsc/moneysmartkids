import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import { motion } from 'framer-motion';
import ParentLayout from '../../Layouts/ParentLayout';
import { ago, bp, date, Empty, Modal, Pop, rm, Stat, StatusChip } from '../../Components/ui';
import ChildProfileFields from '../../Components/ChildProfileFields';
import { ReviewButtons, ReviewCard } from '../../Components/HomeActionCard';
import LiveClassCard from '../../Components/LiveClassCard';

const freeAvatars = ['🐷', '🐱', '🐶'];

const PLAN_TONE = { active: 'bg-emerald-100 text-emerald-700', trialing: 'bg-sky-100 text-sky-700', cancelled: 'bg-amber-100 text-amber-800', grace: 'bg-rose-100 text-rose-700', expired: 'bg-slate-100 text-slate-600' };

export function PlanChip({ sub, hasAccess }) {
    if (!sub) return <span className="chip bg-slate-100 text-slate-600">No plan yet</span>;
    const until = sub.status === 'grace' ? sub.grace_ends_at : sub.ends_at;
    const verb = { active: sub.renews_at ? 'renews' : 'until', trialing: 'trial ends', cancelled: 'until', grace: 'learning until', expired: 'ended' }[sub.status];
    return <span className={`chip ${PLAN_TONE[sub.status] ?? PLAN_TONE.expired}`} title={sub.status_label}>{sub.family ? 'Family plan' : sub.plan} · {verb} {date(until)}</span>;
}

function AddChild({ open, onClose, centres, defaultCentre }) {
    const form = useForm({ name: '', dob: '', gender: '', avatar: '🐷', centre_id: defaultCentre ?? (centres.length === 1 ? centres[0].id : ''), consent: false });
    return (
        <Modal open={open} onClose={onClose} title="Add a child 🎉">
            <form onSubmit={(e) => { e.preventDefault(); form.post(route('parent.children.store'), { onSuccess: () => { form.reset(); onClose(); } }); }}>
                <ChildProfileFields form={form} centres={centres} />
                <label className="label mt-4">Pick an avatar</label>
                <div className="flex gap-3">
                    {freeAvatars.map((a) => (
                        <button type="button" key={a} onClick={() => form.setData('avatar', a)}
                            className={`grid h-14 w-14 place-items-center rounded-2xl text-3xl ${form.data.avatar === a ? 'bg-amber-200 ring-4 ring-amber-400' : 'bg-slate-100'}`}>{a}</button>
                    ))}
                </div>
                <label className="mt-4 flex items-start gap-3 text-sm text-slate-600">
                    <input type="checkbox" className="mt-1 h-5 w-5 accent-emerald-500" checked={form.data.consent} onChange={(e) => form.setData('consent', e.target.checked)} />
                    <span>I am this child's parent or guardian, and I agree to Money Smart Kids and the centre keeping their name, date of birth and learning progress.</span>
                </label>
                {form.errors.consent && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors.consent}</p>}
                <p className="mt-2 text-xs text-slate-500">We'll place your child in this month's class for their age group at the centre. If it's full, the centre will place them.</p>
                <button className="btn-primary mt-5 w-full" disabled={form.processing}>Add child</button>
            </form>
        </Modal>
    );
}

function Approve({ r, onClose }) {
    const form = useForm({ payout_details: '' });
    if (!r) return null;
    const needs = r.reward_type === 'cash' ? 'Bank name, account holder and account number for the child\'s savings account'
        : r.reward_type === 'gold' ? 'Your gold account ID with our gold partner' : null;
    return (
        <Modal open={!!r} onClose={onClose} title={`Approve ${r.child.name}'s reward`}>
            <div className="mb-4 rounded-2xl bg-amber-50 p-4">
                <div className="font-display text-2xl font-extrabold">{r.reward.emoji} {r.reward.label}{r.choice ? ` · ${r.choice}` : ''}</div>
                <div className="font-bold text-slate-600">{bp(r.points)} = {rm(r.rm_value)}{r.reward_type === 'gold' ? ' of gold at today\'s price' : ''}</div>
            </div>
            <form onSubmit={(e) => { e.preventDefault(); form.post(route('parent.redemptions.approve', r.id), { onSuccess: onClose }); }}>
                {needs && (
                    <>
                        <label className="label">{needs}</label>
                        <textarea className="input" rows="3" value={form.data.payout_details} onChange={(e) => form.setData('payout_details', e.target.value)} />
                        <p className="mt-1 text-xs text-slate-500">Stored encrypted and only used by the Money Smart Kids team to send this reward.</p>
                        {form.errors.payout_details && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors.payout_details}</p>}
                    </>
                )}
                {!needs && <p className="text-slate-600">We will send the {r.reward_type === 'donate' ? 'donation certificate' : 'voucher'} to your email.</p>}
                <div className="mt-6 flex gap-3">
                    <button className="btn-primary flex-1" disabled={form.processing}>Approve ✅</button>
                    <button type="button" className="btn-ghost" onClick={() => router.post(route('parent.redemptions.decline', r.id), {}, { onSuccess: onClose })}>Decline</button>
                </div>
            </form>
        </Modal>
    );
}

export default function Dashboard({ familyPlan, children, homeActions = [], liveClasses = [], chores, redemptions, activity, centres = [], defaultCentre = null }) {
    const [adding, setAdding] = useState(false);
    const [approving, setApproving] = useState(null);
    const totalPoints = children.reduce((s, c) => s + c.total_points, 0);
    const covered = children.filter((c) => c.has_access).length;
    const attention = children.filter((c) => !c.has_access || c.subscription?.status === 'grace');
    const todo = homeActions.length + chores.length + redemptions.filter((r) => r.status === 'awaiting_parent').length;

    return (
        <ParentLayout title="Family HQ">
            <motion.h1 initial={{ opacity: 0, y: 10 }} animate={{ opacity: 1, y: 0 }} className="text-4xl font-extrabold">Welcome back! 🎉</motion.h1>
            <p className="mb-6 text-lg text-slate-600">Manage your children's money adventure.</p>

            <div className="grid gap-5 lg:grid-cols-3">
                <Pop className="card lg:col-span-2">
                    <div className="flex flex-wrap items-center justify-between gap-4">
                        <div>
                            <div className="label">Learning plans</div>
                            <div className="font-display text-2xl font-extrabold">
                                {children.length === 0 ? 'Add a child to begin' : `${covered} of ${children.length} ${children.length === 1 ? 'child' : 'children'} learning`}
                            </div>
                            {attention.length > 0 ? (
                                <div className="mt-1 font-semibold text-rose-600">
                                    {attention.map((c) => c.subscription?.status === 'grace' ? `${c.name}: payment overdue` : `${c.name}: no active plan`).join(' · ')}
                                </div>
                            ) : children.length > 0 && <div className="text-slate-600">Plans are per child: RM120 a month or RM1,200 a year.</div>}
                            {familyPlan && <div className="mt-1 text-sm text-slate-500">Your earlier {familyPlan.plan} family plan covers everyone until {date(familyPlan.ends_at)}.</div>}
                        </div>
                        <Link href={route('parent.billing')} className={attention.length ? 'btn-primary btn-sm' : 'btn-ghost btn-sm'}>{attention.length ? 'Choose plans' : 'Plan & billing'}</Link>
                    </div>
                </Pop>
                <Pop delay={0.05} className="rounded-3xl bg-gradient-to-br from-amber-300 to-pink-300 p-6 shadow-soft">
                    <div className="font-display text-2xl font-extrabold">Child login portal 🎮</div>
                    <p className="mt-1 font-semibold text-slate-700">Kids log in with their code at <b>/login → Children</b>, or tap "Play" on a child below.</p>
                    <Link href={route('login', { as: 'kid' })} className="btn-ghost btn-sm mt-3">Open kid login</Link>
                </Pop>
            </div>

            <div className="mt-6 grid gap-4 sm:grid-cols-3">
                <Stat label="Family points" value={totalPoints.toLocaleString()} sub={`≈ ${rm(totalPoints / 100)}`} emoji="🪙" tone="coin" />
                <Stat label="Modules done" value={children.reduce((s, c) => s + c.modules_done, 0)} sub={`across ${children.length} children`} emoji="📚" tone="brand" />
                <Stat label="Needs you" value={todo} sub="home actions, chores & rewards" emoji="👀" tone="berry" />
            </div>

            {liveClasses.length > 0 && (
                <section className="card mb-6">
                    <h2 className="mb-3 text-2xl font-extrabold">💬 Live classes</h2>
                    <div className="space-y-3">{liveClasses.map((lc) => <LiveClassCard key={lc.id} s={lc} />)}</div>
                </section>
            )}

            <section className="mt-8">
                <div className="mb-3 flex items-center justify-between">
                    <h2 className="text-2xl font-extrabold">Your children ({children.length}) 👨‍👩‍👧</h2>
                    <button onClick={() => setAdding(true)} className="btn-primary btn-sm">+ Add child</button>
                </div>
                {children.length === 0 ? <Empty emoji="🐣">Add your first child to start the adventure. Learning opens once you choose a plan.</Empty> : (
                    <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        {children.map((c, i) => (
                            <Pop key={c.id} delay={i * 0.05} className="card">
                                <div className="flex items-center gap-3">
                                    <span className="grid h-16 w-16 place-items-center rounded-2xl bg-gradient-to-br from-amber-100 to-pink-100 text-4xl">{c.avatar}</span>
                                    <div className="flex-1">
                                        <div className="font-display text-2xl font-extrabold">{c.name}</div>
                                        <div className="text-sm font-bold text-slate-500">Age {c.age} · Level {c.level} · {c.xp} XP</div>
                                        <div className="text-xs text-slate-500">🏫 {c.centre?.name ?? 'No centre yet'} · {c.cohort ? `🗓️ ${c.cohort.name}` : '⏳ Waiting for a class'}</div>
                                    </div>
                                </div>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    <PlanChip sub={c.subscription} hasAccess={c.has_access} />
                                    <span className="chip bg-sky-100 text-sky-700">🔑 {c.access_code}</span>
                                    {c.streak_days > 0 && <span className="chip bg-orange-100 text-orange-700">🔥 {c.streak_days} day streak</span>}
                                    <span className="chip bg-emerald-100 text-emerald-700">📚 {c.modules_done}/9</span>
                                </div>
                                <div className="mt-3 grid grid-cols-3 gap-2 text-center">
                                    {[['Pocket', c.balances.pocket, '👛'], ['Vault', c.balances.vault, '🏦'], ['Locked', c.balances.locked, '🔒']].map(([l, v, e]) => (
                                        <div key={l} className="rounded-2xl bg-slate-50 p-2">
                                            <div className="text-xs font-bold text-slate-500">{e} {l}</div>
                                            <div className="font-display text-lg font-extrabold">{v}</div>
                                        </div>
                                    ))}
                                </div>
                                <div className="mt-4 flex gap-2">
                                    {c.has_access
                                        ? <button onClick={() => router.post(route('parent.children.play', c.id))} className="btn-coin btn-sm flex-1">▶ Play</button>
                                        : <Link href={route('parent.billing')} className="btn-primary btn-sm flex-1 text-center">Choose a plan</Link>}
                                    <Link href={route('parent.children.show', c.id)} className="btn-ghost btn-sm flex-1">Details</Link>
                                </div>
                            </Pop>
                        ))}
                    </div>
                )}
            </section>

            <div className="mt-8 grid gap-6 lg:grid-cols-2">
                <section className="card">
                    <h2 className="mb-4 text-2xl font-extrabold">🎁 Reward requests</h2>
                    {redemptions.length === 0 ? <Empty emoji="🏦">No requests. Your kids are saving!</Empty> : (
                        <ul className="space-y-3">
                            {redemptions.map((r) => (
                                <li key={r.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-slate-50 p-3">
                                    <span className="text-3xl">{r.child.avatar}</span>
                                    <div className="flex-1">
                                        <div className="font-bold">{r.child.name} · {r.reward.emoji} {r.reward.label}{r.choice ? ` (${r.choice})` : ''}</div>
                                        <div className="text-sm text-slate-600">{bp(r.points)} = {rm(r.rm_value)}</div>
                                        <StatusChip status={r.status} />
                                        {r.status === 'cooling_off' && <span className="ml-2 text-xs text-slate-500">ready {date(r.cooling_ends_at)}</span>}
                                    </div>
                                    {r.status === 'awaiting_parent' && <button className="btn-primary btn-sm" onClick={() => setApproving(r)}>Review</button>}
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="mt-3 text-xs text-slate-500">Every request waits through a cooling-off period first, so your child can change their mind and keep saving.</p>
                </section>

                <section className="card">
                    <h2 className="mb-4 text-2xl font-extrabold">🏠 Home actions & chores to check</h2>
                    {homeActions.length + chores.length === 0 ? <Empty emoji="✨">Nothing to confirm right now.</Empty> : (
                        <ul className="space-y-3">
                            {homeActions.map((a) => (
                                <li key={'h' + a.id}>
                                    <ReviewCard a={a}>
                                        <ReviewButtons approveLabel="They did it ✅" onApprove={() => router.post(route('parent.home-actions.verify', a.id), {}, { preserveScroll: true })}
                                            onSendBack={(comment) => router.post(route('parent.home-actions.return', a.id), { comment }, { preserveScroll: true })} />
                                    </ReviewCard>
                                </li>
                            ))}
                            {chores.map((c) => (
                                <li key={'c' + c.id} className="flex items-center gap-3 rounded-2xl bg-slate-50 p-3">
                                    <div className="flex-1 font-bold">{c.child.avatar} {c.child.name} · 🧹 {c.title} <span className="text-sm text-slate-500">({c.bonus_points} BP)</span></div>
                                    <button className="btn-primary btn-sm" onClick={() => router.post(route('parent.chores.confirm', c.id))}>Confirm</button>
                                </li>
                            ))}
                        </ul>
                    )}
                </section>
            </div>

            <section className="card mt-6">
                <h2 className="mb-4 text-2xl font-extrabold">⚡ Recent activity</h2>
                {activity.length === 0 ? <Empty>No activity yet.</Empty> : (
                    <ul className="divide-y divide-slate-100">
                        {activity.map((a, i) => (
                            <li key={i} className="flex items-center gap-3 py-2"><span className="text-2xl">{a.emoji}</span><span className="flex-1 font-semibold">{a.message}</span><span className="text-sm text-slate-400">{ago(a.at)}</span></li>
                        ))}
                    </ul>
                )}
            </section>

            <AddChild open={adding} onClose={() => setAdding(false)} centres={centres} defaultCentre={defaultCentre} />
            <Approve r={approving} onClose={() => setApproving(null)} />
        </ParentLayout>
    );
}
