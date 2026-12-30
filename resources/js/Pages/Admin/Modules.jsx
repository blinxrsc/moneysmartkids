import { Link, useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';

function NewModule({ tiers, games, journeyLength, taken }) {
    const form = useForm({ title: '', tier: Object.keys(tiers)[0], sequence: '', game_key: games[0]?.key ?? '' });
    const free = Array.from({ length: journeyLength }, (_, i) => i + 1).filter((n) => !taken[form.data.tier]?.includes(n));
    const err = (k) => form.errors[k] && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors[k]}</p>;
    return (
        <form className="card mb-6 grid gap-3 md:grid-cols-5" onSubmit={(e) => { e.preventDefault(); form.post(route('admin.modules.store')); }}>
            <div className="md:col-span-5"><h2 className="text-xl font-extrabold">+ New module</h2><p className="text-sm text-slate-500">Starts as a hidden draft. Add its lessons and quiz, then publish it.</p></div>
            <div className="md:col-span-2"><label className="label">Title</label><input className="input" value={form.data.title} onChange={(e) => form.setData('title', e.target.value)} />{err('title')}</div>
            <div><label className="label">Age group</label><select className="input" value={form.data.tier} onChange={(e) => form.setData({ ...form.data, tier: e.target.value, sequence: '' })}>{Object.entries(tiers).map(([k, t]) => <option key={k} value={k}>{t.name}</option>)}</select></div>
            <div><label className="label">Month</label><select className="input" value={form.data.sequence} onChange={(e) => form.setData('sequence', e.target.value)}><option value="">Choose…</option>{free.map((n) => <option key={n} value={n}>Month {n}</option>)}</select>{err('sequence')}</div>
            <div><label className="label">Game engine</label><select className="input" value={form.data.game_key} onChange={(e) => form.setData('game_key', e.target.value)}>{games.map((g) => <option key={g.key} value={g.key}>{g.key} (as in {g.example})</option>)}</select></div>
            <div className="md:col-span-5"><button className="btn-primary btn-sm" disabled={form.processing}>Create draft</button></div>
        </form>
    );
}

export default function Modules({ modules, tiers, journeyLength, games }) {
    const taken = Object.fromEntries(Object.keys(tiers).map((t) => [t, modules.filter((m) => m.tier === t && m.sequence).map((m) => m.sequence)]));
    return (
        <AdminLayout title="Modules & content">
            <p className="mb-4 text-slate-600">Each age group has a {journeyLength}-month journey: one module a month, released to every cohort on its own schedule. Edit each module's text, weeks, Bonus Points and quiz, and upload videos, images or PDFs.</p>
            <NewModule tiers={tiers} games={games} journeyLength={journeyLength} taken={taken} />
            {Object.entries(tiers).map(([key, tier]) => {
                const list = modules.filter((m) => m.tier === key);
                const live = list.filter((m) => m.sequence && m.is_published).length;
                return (
                    <section key={key} className="mb-6">
                        <h2 className="mb-2 flex items-center gap-2 text-xl font-extrabold">{tier.emoji} {tier.name} <span className="chip bg-white text-slate-500">ages {tier.ages}</span>
                            <span className={`chip ${live === journeyLength ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800'}`}>{live} of {journeyLength} months ready</span></h2>
                        <div className="card overflow-x-auto p-0">
                            <table className="w-full text-left">
                                <thead className="bg-slate-50 text-sm text-slate-500"><tr><th className="p-3">Month</th><th>Module</th><th>Ages</th><th>BP</th><th>Lessons</th><th>Quiz</th><th>Status</th><th /></tr></thead>
                                <tbody>
                                    {list.map((m) => (
                                        <tr key={m.id} className="border-t">
                                            <td className="p-3 font-bold">{m.sequence ?? <span className="text-slate-400" title="Not on the journey">—</span>}</td>
                                            <td className="font-bold">{m.emoji} {m.title}</td>
                                            <td>{m.age_min}–{m.age_max}</td>
                                            <td>{m.bonus_points}</td>
                                            <td>{m.lessons_count}</td>
                                            <td>{m.questions_count}</td>
                                            <td>{m.is_published ? <span className="chip bg-emerald-100 text-emerald-700">Live</span> : <span className="chip bg-slate-100">Draft</span>}</td>
                                            <td className="p-3 text-right"><Link href={route('admin.modules.edit', m.id)} className="btn-ghost btn-sm">Edit</Link></td>
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                        </div>
                    </section>
                );
            })}
        </AdminLayout>
    );
}
