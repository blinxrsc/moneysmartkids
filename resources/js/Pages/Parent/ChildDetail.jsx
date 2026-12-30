import { useState } from 'react';
import { Link, router, useForm } from '@inertiajs/react';
import ChildProfileFields from '../../Components/ChildProfileFields';
import { ReviewButtons, ReviewCard } from '../../Components/HomeActionCard';
import ParentLayout from '../../Layouts/ParentLayout';
import { bp, date, Empty, Modal, Pop, rm, Stat, StatusChip } from '../../Components/ui';

export default function ChildDetail({ child, modules, chores, transactions, locks, redemptions, centres = [], homeActions = [] }) {
    const chore = useForm({ title: '', bonus_points: 10 });
    const [editing, setEditing] = useState(false);
    const profile = useForm({ name: child.name, dob: child.dob ?? '', gender: child.gender ?? '', centre_id: child.centre?.id ?? '' });
    return (
        <ParentLayout title={child.name}>
            <Link href={route('parent.dashboard')} className="font-bold text-sky-600">← Family HQ</Link>
            <div className="mt-3 flex flex-wrap items-center gap-4">
                <span className="grid h-20 w-20 place-items-center rounded-3xl bg-gradient-to-br from-amber-100 to-pink-100 text-5xl shadow-soft">{child.avatar}</span>
                <div className="flex-1">
                    <h1 className="text-4xl font-extrabold">{child.name}</h1>
                    <div className="font-bold text-slate-500">Age {child.age} · Level {child.level} · Code <span className="font-mono">{child.access_code}</span></div>
                    <div className="text-sm text-slate-500">🏫 {child.centre?.name ?? 'No centre yet'} · {child.cohort ? `🗓️ ${child.cohort.name}` : '⏳ The centre will place your child in a class'}</div>
                </div>
                <button className="btn-coin btn-sm" onClick={() => router.post(route('parent.children.play', child.id))}>▶ Play as {child.name}</button>
                <button className="btn-ghost btn-sm" onClick={() => setEditing(true)}>Edit profile</button>
                <button className="btn-ghost btn-sm" onClick={() => router.post(route('parent.children.code', child.id))}>New code</button>
            </div>

            <div className="mt-6 grid gap-4 sm:grid-cols-4">
                <Stat label="Pocket" value={child.balances.pocket} emoji="👛" tone="sky" />
                <Stat label="Vault" value={child.balances.vault} emoji="🏦" tone="brand" />
                <Stat label="Locked goals" value={child.balances.locked} emoji="🔒" tone="grape" />
                <Stat label="Worth" value={rm(child.total_points / 100)} sub={bp(child.total_points)} emoji="🪙" tone="coin" />
            </div>

            <section className="card mt-6">
                {homeActions.length > 0 && (
                    <div className="mb-6">
                        <h2 className="mb-3 text-2xl font-extrabold">🏠 Home actions</h2>
                        <div className="grid gap-3 md:grid-cols-2">{homeActions.map((a) => (
                            <ReviewCard key={a.id} a={a}>
                                {a.status === 'submitted' && <ReviewButtons approveLabel="They did it ✅" onApprove={() => router.post(route('parent.home-actions.verify', a.id), {}, { preserveScroll: true })}
                                    onSendBack={(comment) => router.post(route('parent.home-actions.return', a.id), { comment }, { preserveScroll: true })} />}
                            </ReviewCard>
                        ))}</div>
                    </div>
                )}
                <h2 className="mb-1 text-2xl font-extrabold">📚 Learning journey</h2>
                <p className="mb-4 text-sm text-slate-500">One module a month. Week 1 is the class at the centre, week 2 the story and home action, week 3 the live online class, week 4 the game and quiz.</p>
                {(() => {
                    const now = modules.find((m) => m.journey?.status === 'current');
                    if (!now) return null;
                    const w = now.journey.weeks.find((x) => x.week === now.journey.current_week);
                    return (
                        <div className="mb-4 rounded-2xl bg-amber-50 p-4">
                            <div className="label">This month</div>
                            <div className="font-display text-xl font-extrabold">{now.emoji} {now.title}{w ? ` · Week ${w.week}: ${w.emoji} ${w.title}` : ''}</div>
                            {w && now.week_notes?.[w.week] && <p className="mt-1 text-slate-700">{now.week_notes[w.week]}</p>}
                            {now.parent_notes?.map((n) => (
                                <div key={n.id} className="mt-2 rounded-xl bg-white p-3 text-sm">
                                    <b>👪 {n.title}</b>
                                    {n.body && <p className="mt-1 whitespace-pre-line text-slate-600">{n.body}</p>}
                                    {n.media && <a className="font-bold text-sky-600" href={n.media} target="_blank" rel="noreferrer">Open ↗</a>}
                                </div>
                            ))}
                        </div>
                    );
                })()}
                <div className="grid gap-3 md:grid-cols-3">
                    {modules.map((m) => {
                        const p = m.progress;
                        const j = m.journey;
                        const steps = p ? [p.lesson, p.game, p.quiz_score !== null] : [false, false, false];
                        return (
                            <div key={m.id} className={`rounded-2xl p-4 ${p?.completed ? 'bg-emerald-50' : j?.status === 'current' ? 'bg-amber-50' : 'bg-slate-50'}`}>
                                <div className="font-bold">{m.emoji} {j ? `Month ${j.sequence}` : 'Extra'} · {m.title}</div>
                                {j && <div className="text-xs text-slate-500">{j.status === 'upcoming' ? `Opens ${date(j.starts_on)}` : j.status === 'held' ? 'On hold by HQ' : `${date(j.starts_on)} – ${date(j.ends_on)}`}</div>}
                                {m.stories?.map((st) => <div key={st.title} className="mt-1 text-xs font-bold text-violet-700">📖 {st.title}: {st.completed ? `best ${st.best_score}%${st.plays > 1 ? ` · played ${st.plays}×` : ''}` : 'not finished yet'}</div>)}
                                <div className="mt-2 flex gap-1">
                                    {['Story', 'Game', 'Quiz'].map((s, i) => <span key={s} className={`chip ${steps[i] ? 'bg-emerald-200 text-emerald-800' : 'bg-white text-slate-400'}`}>{steps[i] ? '✓' : '○'} {s}</span>)}
                                </div>
                                <div className="mt-2 text-sm text-slate-600">{p?.completed ? `✅ Completed · +${m.bonus_points} BP` : p ? 'In progress' : 'Not started'}</div>
                            </div>
                        );
                    })}
                </div>
            </section>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <section className="card">
                    <h2 className="mb-3 text-2xl font-extrabold">🧹 Chores</h2>
                    <form className="flex flex-wrap gap-2" onSubmit={(e) => { e.preventDefault(); chore.post(route('parent.chores.store', child.id), { onSuccess: () => chore.reset() }); }}>
                        <input className="input flex-1" placeholder="e.g. Make your bed" value={chore.data.title} onChange={(e) => chore.setData('title', e.target.value)} />
                        <input className="input w-24" type="number" min="5" max="50" value={chore.data.bonus_points} onChange={(e) => chore.setData('bonus_points', e.target.value)} title="Bonus Points" />
                        <button className="btn-primary btn-sm">Add</button>
                    </form>
                    <p className="mt-1 text-xs text-slate-500">Chore points are capped each week in the program rules.</p>
                    <ul className="mt-3 space-y-2">
                        {chores.map((c) => (
                            <li key={c.id} className="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2">
                                <span className="font-semibold">{c.title} <span className="text-sm text-slate-500">· {c.bonus_points} BP</span></span>
                                {c.status === 'done' ? <button className="btn-primary btn-sm" onClick={() => router.post(route('parent.chores.confirm', c.id))}>Confirm</button>
                                    : <span className="chip bg-slate-200">{c.status}</span>}
                            </li>
                        ))}
                    </ul>
                </section>

                <section className="card">
                    <h2 className="mb-3 text-2xl font-extrabold">🎁 Rewards & goals</h2>
                    {redemptions.length === 0 && locks.length === 0 && <Empty>No rewards or goals yet.</Empty>}
                    <ul className="space-y-2">
                        {redemptions.map((r) => (
                            <li key={r.id} className="flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2">
                                <span className="font-semibold">{r.reward.emoji} {r.reward.label} · {rm(r.rm_value)}{r.gold_grams ? ` (${r.gold_grams} g)` : ''}</span>
                                <StatusChip status={r.status} />
                            </li>
                        ))}
                        {locks.map((l) => (
                            <li key={'l' + l.id} className="flex items-center justify-between rounded-xl bg-violet-50 px-3 py-2">
                                <span className="font-semibold">🔒 {l.goal} · {bp(l.amount)}</span>
                                <span className="text-sm text-slate-500">{l.status === 'locked' ? `until ${date(l.unlocks_at)}` : l.status}</span>
                            </li>
                        ))}
                    </ul>
                </section>
            </div>

            <section className="card mt-6">
                <h2 className="mb-3 text-2xl font-extrabold">📜 Points history</h2>
                <table className="w-full text-left text-sm">
                    <thead><tr className="text-slate-500"><th className="py-1">Date</th><th>What</th><th>Where</th><th className="text-right">Points</th></tr></thead>
                    <tbody>
                        {transactions.map((t, i) => (
                            <tr key={i} className="border-t">
                                <td className="py-2">{date(t.created_at)}</td><td>{t.description}</td><td className="capitalize">{t.bucket}</td>
                                <td className={`text-right font-bold ${t.amount > 0 ? 'text-emerald-600' : 'text-rose-500'}`}>{t.amount > 0 ? '+' : ''}{t.amount}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </section>

            <Modal open={editing} onClose={() => setEditing(false)} title={`Edit ${child.name}'s profile`}>
                <form onSubmit={(e) => { e.preventDefault(); profile.put(route('parent.children.update', child.id), { preserveScroll: true, onSuccess: () => setEditing(false) }); }}>
                    <ChildProfileFields form={profile} centres={centres} />
                    <p className="mt-3 text-xs text-slate-500">Changing centre removes your child from their current class; the new centre will place them.</p>
                    <button className="btn-primary mt-5 w-full" disabled={profile.processing}>Save profile</button>
                </form>
            </Modal>

            <button className="mt-8 text-sm font-bold text-rose-500" onClick={() => { if (window.confirm(`Remove ${child.name}'s profile and all their points?`)) router.delete(route('parent.children.destroy', child.id)); }}>Remove this child</button>
        </ParentLayout>
    );
}
