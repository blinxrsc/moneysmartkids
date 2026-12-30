import { Link } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { CohortStatus, day } from '../../Components/staff';
import { router } from '@inertiajs/react';
import { ReviewButtons, ReviewCard } from '../../Components/HomeActionCard';
import { classTime, JoinButton } from '../../Components/LiveClassCard';
import { Empty, Mubin } from '../../Components/ui';

export default function Dashboard({ centre, cohorts, modules, weeks, reviews = [], liveClasses = [] }) {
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
                {liveClasses.length > 0 && (
                    <section className="card lg:col-span-2">
                        <h2 className="mb-3 text-xl font-extrabold">💬 Live classes</h2>
                        <ul className="space-y-2">{liveClasses.map((lc) => (
                            <li key={lc.id} className="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-violet-50 p-3">
                                <div>
                                    <div className="font-bold">{lc.module?.emoji} {lc.title} {lc.is_trainer && <span className="chip ml-1 bg-violet-200 text-violet-800">You're the trainer</span>}</div>
                                    <div className="text-sm text-slate-600">{classTime(lc.starts_at)} · {lc.duration_minutes} min · {lc.invited}/{lc.capacity} booked{lc.mine ? ` · ${lc.mine} from your cohorts` : ''}{lc.trainer && !lc.is_trainer ? ` · trainer ${lc.trainer.name}` : ''}</div>
                                </div>
                                <div className="flex items-center gap-3">
                                    <JoinButton s={lc} />
                                    {lc.is_trainer && <Link href={route('live-classes.show', lc.id)} className="btn-ghost btn-sm">Register</Link>}
                                </div>
                            </li>
                        ))}</ul>
                    </section>
                )}
                {reviews.length > 0 && (
                    <section className="card lg:col-span-2">
                        <h2 className="mb-1 text-xl font-extrabold">🏠 Home actions to review ({reviews.length})</h2>
                        <p className="mb-3 text-sm text-slate-500">Parents have confirmed these. Approve to complete them and pay the points, or send back to the child with a comment.</p>
                        <div className="grid gap-3 md:grid-cols-2">{reviews.map((a) => (
                            <ReviewCard key={a.id} a={a}>
                                <ReviewButtons approveLabel="Approve ✅" commentForApprove onApprove={(comment) => router.post(route('home-actions.approve', a.id), { comment }, { preserveScroll: true })}
                                    onSendBack={(comment) => router.post(route('home-actions.send-back', a.id), { comment }, { preserveScroll: true })} />
                            </ReviewCard>
                        ))}</div>
                    </section>
                )}
                <section className="card">
                    <h2 className="mb-3 text-xl font-extrabold">My cohorts</h2>
                    {cohorts.length === 0 ? <Empty emoji="🗓️">You haven't been assigned to a cohort yet.</Empty> : (
                        <ul className="divide-y">{cohorts.map((c) => (
                            <li key={c.id} className="py-3">
                                <div className="flex items-center justify-between">
                                    <span className="font-semibold">{c.name} {c.role === 'lead' && <span className="chip ml-1 bg-amber-100 text-amber-800">Lead</span>}</span>
                                    <span className="flex items-center gap-2 text-sm text-slate-500">{c.students.length} {c.students.length === 1 ? 'student' : 'students'} <CohortStatus status={c.status} /></span>
                                </div>
                                <div className="mt-2 flex flex-wrap items-center justify-between gap-2 rounded-xl bg-amber-50 p-2 text-sm">
                                    <span>
                                        {c.now.current ? <>⭐ Now: <b>{c.now.current.emoji} Month {c.now.current.sequence} · {c.now.current.title}</b>, week {c.now.current.week} ({weeks[c.now.current.week]?.title})</>
                                            : c.now.gap ? <>⚠️ Month {c.now.gap} has no module yet</> : <>No module running now</>}
                                        {c.now.next && <span className="text-slate-500"> · next: {c.now.next.emoji} {c.now.next.title} on {day(c.now.next.starts_on)}</span>}
                                    </span>
                                    <Link href={route('cohorts.journey', c.id)} className="font-bold text-sky-700">Journey & materials →</Link>
                                </div>
                                {c.students.length > 0 && (
                                    <ul className="mt-2 space-y-1 rounded-xl bg-slate-50 p-2 text-sm">{c.students.map((s) => (
                                        <li key={s.id} className="flex justify-between gap-2"><span>{s.avatar} <b>{s.name}</b> · {s.age ?? '—'} yrs{!s.has_access && <span className="chip ml-1 bg-rose-100 text-xs text-rose-700">plan not active</span>}
                                            <span className="ml-1 text-xs text-slate-500">🏠 {s.home_actions.completed ?? 0} done{(s.home_actions.submitted ?? 0) + (s.home_actions.parent_verified ?? 0) ? ` · ${(s.home_actions.submitted ?? 0) + (s.home_actions.parent_verified ?? 0)} being checked` : ''}{s.overdue ? <b className="text-rose-600"> · {s.overdue} late</b> : ''}</span></span><span className="text-slate-500">{s.parent}{s.phone ? ` · ${s.phone}` : ''}</span></li>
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
