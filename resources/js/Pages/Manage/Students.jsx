import { useState } from 'react';
import { router } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { day, FilterSelect } from '../../Components/staff';
import { Empty } from '../../Components/ui';

const GENDER = { male: 'Boy', female: 'Girl' };

export default function Students({ students, centres, cohorts, tiers, filters, unassigned }) {
    const [q, setQ] = useState(filters.q ?? '');
    const apply = (patch) => router.get(route('manage.students.index'), { ...filters, q, ...patch }, { preserveState: true, preserveScroll: true, replace: true });
    const cohortOptions = cohorts.filter((c) => !filters.centre || String(c.centre_id) === String(filters.centre));

    const assign = (student, cohortId) => router.post(route('manage.students.assign', student.id), { cohort_id: cohortId || null }, { preserveScroll: true });

    return (
        <StaffLayout title="Students">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <p className="text-slate-600">Children registered to your centre{centres.length > 1 ? 's' : ''} by their parents. Place each child in a cohort for their age group.</p>
                </div>
                {unassigned > 0 && (
                    <button onClick={() => apply({ cohort: 'none' })} className="chip bg-amber-100 px-4 py-2 text-amber-800">⏳ {unassigned} waiting for a cohort</button>
                )}
            </div>

            <div className="card mt-6 flex flex-wrap items-center gap-3 py-4">
                {centres.length > 1 && <FilterSelect value={filters.centre} options={centres} onChange={(v) => apply({ centre: v, cohort: null })} />}
                <select className="input w-auto py-2" value={filters.cohort ?? ''} onChange={(e) => apply({ cohort: e.target.value || null })}>
                    <option value="">All cohorts</option>
                    <option value="none">Not in a cohort yet</option>
                    {cohortOptions.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
                <form onSubmit={(e) => { e.preventDefault(); apply({}); }} className="flex flex-1 gap-2">
                    <input className="input py-2" placeholder="Search child, parent or email" value={q} onChange={(e) => setQ(e.target.value)} />
                    <button className="btn-ghost btn-sm">Search</button>
                </form>
            </div>

            <div className="card mt-4 overflow-x-auto p-0">
                {students.length === 0 ? <div className="p-6"><Empty emoji="🎒">No students match these filters.</Empty></div> : (
                    <table className="w-full text-left text-sm">
                        <thead className="bg-slate-50 text-xs uppercase text-slate-500">
                            <tr><th className="px-4 py-3">Child</th><th className="px-4 py-3">Age group</th><th className="px-4 py-3">Parent</th>{centres.length > 1 && <th className="px-4 py-3">Centre</th>}<th className="px-4 py-3">Cohort</th><th className="px-4 py-3">Registered</th></tr>
                        </thead>
                        <tbody>
                            {students.map((s) => {
                                const options = cohorts.filter((c) => c.centre_id === s.centre?.id && c.age_group === s.age_group);
                                return (
                                    <tr key={s.id} className="border-t border-slate-100">
                                        <td className="px-4 py-3">
                                            <div className="flex items-center gap-3"><span className="text-2xl">{s.avatar}</span>
                                                <div><div className="font-bold">{s.name}</div><div className="text-xs text-slate-500">{s.age !== null ? `${s.age} yrs` : '—'}{s.gender ? ` · ${GENDER[s.gender]}` : ''}{s.dob ? ` · born ${day(s.dob)}` : ''}</div></div>
                                            </div>
                                        </td>
                                        <td className="px-4 py-3">{tiers[s.age_group]?.name ?? '—'}</td>
                                        <td className="px-4 py-3"><div className="font-bold">{s.parent?.name}</div><div className="text-xs text-slate-500">{s.parent?.email}{s.parent?.phone ? ` · ${s.parent.phone}` : ''}</div></td>
                                        {centres.length > 1 && <td className="px-4 py-3">{s.centre?.code}</td>}
                                        <td className="px-4 py-3">
                                            <select className={`input w-64 py-1.5 text-sm ${s.cohort ? '' : 'border-amber-300 bg-amber-50'}`} value={s.cohort?.id ?? ''} onChange={(e) => assign(s, e.target.value)} aria-label={`Cohort for ${s.name}`}>
                                                <option value="">— Not in a cohort —</option>
                                                {s.cohort && !options.some((c) => c.id === s.cohort.id) && <option value={s.cohort.id}>{s.cohort.name}</option>}
                                                {options.map((c) => <option key={c.id} value={c.id}>{c.name} ({c.students_count}{c.capacity ? `/${c.capacity}` : ''})</option>)}
                                            </select>
                                            {options.length === 0 && !s.cohort && <div className="mt-1 text-xs text-slate-500">No open cohort for this age group, so create one under Cohorts.</div>}
                                        </td>
                                        <td className="px-4 py-3 text-slate-500">{day(s.created_at)}</td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                )}
            </div>
        </StaffLayout>
    );
}
