import StaffLayout from '../../Layouts/StaffLayout';
import { CohortStatus } from '../../Components/staff';
import { Empty, Mubin } from '../../Components/ui';

export default function Dashboard({ centre, cohorts, modules }) {
    return (
        <StaffLayout title="My classes">
            <div className="mb-6 flex items-center gap-4 rounded-3xl bg-gradient-to-r from-sky-400 to-emerald-400 p-5 text-white shadow-soft">
                <Mubin size={110} />
                <div>
                    <div className="font-display text-2xl font-extrabold">Welcome, cikgu!</div>
                    <div className="font-semibold">{centre ? `${centre.name} (${centre.code})` : 'Money Smart Kids HQ'}</div>
                </div>
            </div>
            <div className="grid gap-6 lg:grid-cols-2">
                <section className="card">
                    <h2 className="mb-3 text-xl font-extrabold">My cohorts</h2>
                    {cohorts.length === 0 ? <Empty emoji="🗓️">You haven't been assigned to a cohort yet.</Empty> : (
                        <ul className="divide-y">{cohorts.map((c) => (
                            <li key={c.id} className="py-3">
                                <div className="flex items-center justify-between">
                                    <span className="font-semibold">{c.name} {c.role === 'lead' && <span className="chip ml-1 bg-amber-100 text-amber-800">Lead</span>}</span>
                                    <span className="flex items-center gap-2 text-sm text-slate-500">{c.students.length} students <CohortStatus status={c.status} /></span>
                                </div>
                                {c.students.length > 0 && (
                                    <ul className="mt-2 space-y-1 rounded-xl bg-slate-50 p-2 text-sm">{c.students.map((s) => (
                                        <li key={s.id} className="flex justify-between gap-2"><span>{s.avatar} <b>{s.name}</b> · {s.age ?? '—'} yrs{!s.has_access && <span className="chip ml-1 bg-rose-100 text-xs text-rose-700">plan not active</span>}</span><span className="text-slate-500">{s.parent}{s.phone ? ` · ${s.phone}` : ''}</span></li>
                                    ))}</ul>
                                )}
                            </li>
                        ))}</ul>
                    )}
                </section>
                <section className="card">
                    <h2 className="mb-3 text-xl font-extrabold">Modules I teach</h2>
                    {modules.length === 0 ? <Empty emoji="📚">No modules assigned yet.</Empty> : (
                        <ul className="space-y-2">{modules.map((m) => (
                            <li key={m.id} className="rounded-2xl bg-slate-50 p-3"><div className="font-bold">{m.emoji} {m.number}. {m.title}</div><div className="text-sm text-slate-600">{m.summary}</div></li>
                        ))}</ul>
                    )}
                </section>
            </div>
            <p className="mt-6 text-sm text-slate-500">Attendance, home action reviews and student progress arrive in the next modules.</p>
        </StaffLayout>
    );
}
