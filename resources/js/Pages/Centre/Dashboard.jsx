import { Link, router } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { classTime } from '../../Components/LiveClassCard';
import { CentreStatus, CohortStatus, Detail, day, FeeStatus, money, RoyaltyBar } from '../../Components/staff';
import { Empty, Mubin } from '../../Components/ui';

export default function Dashboard({ liveClasses = [], centres, centre, fees, cohorts }) {
    if (!centre) {
        return (
            <StaffLayout title="My centre">
                <div className="card flex flex-col items-center gap-4 text-center">
                    <Mubin size={160} />
                    <p className="text-lg font-bold">Your centre hasn't been linked to this account yet.</p>
                    <p className="text-slate-600">Money Smart Kids HQ will set it up. Please contact HQ if this takes longer than expected.</p>
                </div>
            </StaffLayout>
        );
    }
    const unpaid = fees.filter((f) => ['unpaid', 'overdue'].includes(f.status));
    return (
        <StaffLayout title={centre.name} actions={centres.length > 1 && (
            <select className="input w-auto py-2" value={centre.id} onChange={(e) => router.get(route('centre.dashboard'), { centre: e.target.value })}>
                {centres.map((c) => <option key={c.id} value={c.id}>{c.code} · {c.name}</option>)}
            </select>
        )}>
            <div className="mb-6 flex flex-wrap items-center gap-3">
                <span className="chip bg-white text-slate-600">{centre.code}</span>
                <CentreStatus status={centre.status} />
                {centre.expiry_warning && <span className="chip bg-amber-100 text-amber-800">⚠️ Your licence ends in {centre.days_to_expiry} days. HQ will contact you about renewal.</span>}
                {centre.status === 'pending' && <span className="chip bg-amber-100 text-amber-800">Pay your licence fee below to activate your centre.</span>}
            </div>

            {unpaid.length > 0 && (
                <section className="mb-6 rounded-3xl border-2 border-amber-200 bg-amber-50 p-5">
                    <h2 className="mb-3 text-xl font-extrabold">Licence fee to pay</h2>
                    {unpaid.map((f) => (
                        <div key={f.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-white p-4">
                            <div><div className="font-bold">{f.description}</div><div className="text-sm text-slate-500">{f.reference} · due {day(f.due_date)} <FeeStatus status={f.status} /></div></div>
                            <div className="flex items-center gap-3">
                                <span className="font-display text-2xl font-extrabold">{money(f.amount)}</span>
                                <button className="btn-primary btn-sm" onClick={() => router.post(route('centre.fees.pay', f.id))}>Pay now</button>
                            </div>
                        </div>
                    ))}
                    <p className="mt-2 text-sm text-amber-800">Paying by bank transfer instead? Send the reference to HQ and they will mark it paid.</p>
                </section>
            )}

            <div className="grid gap-6 lg:grid-cols-3">
                <section className="card lg:col-span-2">
                    <h2 className="mb-4 text-xl font-extrabold">Licence</h2>
                    <dl className="grid gap-4 sm:grid-cols-3">
                        <Detail label="Package">{centre.package_detail?.name}</Detail>
                        <Detail label="Licence period">{centre.licence_start ? `${day(centre.licence_start)} – ${day(centre.licence_end)}` : 'Starts when the fee is paid'}</Detail>
                        <Detail label="Student limit">{centre.package_detail ? (centre.package_detail.max_students ?? 'Unlimited') : null}</Detail>
                        <Detail label="Students with an active plan">{`${centre.paying_students} of ${centre.students_count ?? 0}`}</Detail>
                        <Detail label="Company">{centre.company_name}</Detail>
                        <Detail label="SSM number">{centre.ssm_number}</Detail>
                        <Detail label="Address">{centre.address}</Detail>
                    </dl>
                    {centre.package_detail?.features?.length > 0 && (
                        <ul className="mt-4 grid gap-1 sm:grid-cols-2">{centre.package_detail.features.map((f) => <li key={f} className="font-semibold text-slate-700">✅ {f}</li>)}</ul>
                    )}
                </section>
                <section className="card">
                    <h2 className="mb-2 text-xl font-extrabold">Royalty per student</h2>
                    <p className="mb-4 text-sm text-slate-600">How each student's monthly or yearly fee is shared between HQ and your centre.</p>
                    <RoyaltyBar hq={centre.royalty_hq_percent} centre={centre.royalty_centre_percent} />
                    <p className="mt-4 text-sm text-slate-600">Example: on a RM120 monthly fee your centre receives <b>{money(120 * centre.royalty_centre_percent / 100)}</b>.</p>
                </section>
            </div>

            <div className="mt-6 grid gap-6 lg:grid-cols-2">
                <section className="card">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-xl font-extrabold">Cohorts</h2>
                        <Link href={route('manage.cohorts.index')} className="btn-ghost btn-sm">Manage</Link>
                    </div>
                    {cohorts.length === 0 ? <Empty emoji="🗓️">No cohorts yet.</Empty> : (
                        <ul className="divide-y">{cohorts.map((c) => (
                            <li key={c.id} className="flex items-center justify-between py-2"><span className="font-semibold">{c.name}</span><span className="flex items-center gap-2 text-sm text-slate-500">{c.students_count}{c.capacity ? `/${c.capacity}` : ''} students · {c.teachers_count} teachers <CohortStatus status={c.status} /></span></li>
                        ))}</ul>
                    )}
                </section>
                <section className="card">
                    <h2 className="mb-3 text-xl font-extrabold">💬 Upcoming live classes</h2>
                    {liveClasses.length === 0 ? <p className="text-sm text-slate-500">None scheduled for your centre yet. HQ schedules them.</p> : (
                        <ul className="space-y-2 text-sm">{liveClasses.map((lc) => (
                            <li key={lc.id} className="rounded-xl bg-violet-50 p-3"><b>{lc.module?.emoji} {lc.title}</b><div className="text-slate-600">{classTime(lc.starts_at)} · {lc.students} of your students{lc.trainer ? ` · ${lc.trainer.name}` : ''}</div></li>
                        ))}</ul>
                    )}
                </section>
                <section className="card">
                    <div className="mb-3 flex items-center justify-between">
                        <h2 className="text-xl font-extrabold">Teachers ({centre.teachers_count})</h2>
                        <Link href={route('manage.teachers.index')} className="btn-ghost btn-sm">Manage</Link>
                    </div>
                    <h3 className="mb-2 mt-4 font-extrabold">Payment history</h3>
                    {fees.filter((f) => f.status === 'paid').length === 0 ? <p className="text-sm text-slate-500">No payments yet.</p> : (
                        <ul className="divide-y text-sm">{fees.filter((f) => f.status === 'paid').map((f) => (
                            <li key={f.id} className="flex justify-between py-2"><span>{f.reference} · {f.description}</span><span className="font-bold">{money(f.amount)}</span></li>
                        ))}</ul>
                    )}
                </section>
            </div>
        </StaffLayout>
    );
}
