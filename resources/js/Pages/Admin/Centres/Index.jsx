import { Link, router } from '@inertiajs/react';
import StaffLayout from '../../../Layouts/StaffLayout';
import { CentreStatus, day, money } from '../../../Components/staff';
import { Empty } from '../../../Components/ui';

const tabs = [[null, 'All'], ['active', 'Active'], ['pending', 'Pending'], ['expired', 'Expired'], ['suspended', 'Suspended'], ['terminated', 'Terminated']];

export default function Index({ centres, status, counts, expiring }) {
    const total = Object.values(counts).reduce((a, b) => a + b, 0);
    return (
        <StaffLayout title="Centres" actions={<Link href={route('admin.centres.create')} className="btn-primary btn-sm">+ New centre</Link>}>
            {expiring > 0 && (
                <div className="mb-4 rounded-2xl border-2 border-amber-200 bg-amber-50 p-4 font-bold text-amber-800">
                    ⚠️ {expiring} {expiring === 1 ? 'licence ends' : 'licences end'} within 60 days. Look for the warning sign below.
                </div>
            )}
            <div className="mb-4 flex flex-wrap gap-2">
                {tabs.map(([key, label]) => (
                    <button key={label} onClick={() => router.get(route('admin.centres.index'), key ? { status: key } : {}, { preserveState: true })}
                        className={`chip px-4 py-2 text-sm ${status === key ? 'bg-slate-900 text-white' : 'bg-white'}`}>
                        {label} ({key ? counts[key] || 0 : total})
                    </button>
                ))}
            </div>
            {centres.length === 0 ? <Empty emoji="🏫">No centres here yet.</Empty> : (
                <div className="card overflow-x-auto p-0">
                    <table className="w-full text-left">
                        <thead className="bg-slate-50 text-sm text-slate-500">
                            <tr><th className="p-3">Centre</th><th>Owner</th><th>Package</th><th>Licence ends</th><th>Royalty HQ/centre</th><th>Teachers</th><th>Outstanding</th><th>Status</th></tr>
                        </thead>
                        <tbody>
                            {centres.map((c) => (
                                <tr key={c.id} className="cursor-pointer border-t hover:bg-sky-50" onClick={() => router.visit(route('admin.centres.show', c.id))}>
                                    <td className="p-3"><div className="font-bold">{c.name}</div><div className="text-xs text-slate-500">{c.code}{c.city ? ` · ${c.city}` : ''}</div></td>
                                    <td className="text-sm">{c.owner?.name || <span className="text-slate-400">No owner</span>}</td>
                                    <td className="text-sm">{c.package?.name || '—'}</td>
                                    <td className="text-sm">{day(c.licence_end)} {c.expiry_warning && <span title={`${c.days_to_expiry} days left`}>⚠️</span>}</td>
                                    <td className="text-sm">{c.royalty_hq_percent}% / {c.royalty_centre_percent}%</td>
                                    <td className="text-sm">{c.teachers_count}</td>
                                    <td className={`text-sm font-bold ${c.outstanding > 0 ? 'text-rose-600' : 'text-slate-400'}`}>{c.outstanding > 0 ? money(c.outstanding) : '—'}</td>
                                    <td className="pr-3"><CentreStatus status={c.status} /></td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            )}
        </StaffLayout>
    );
}
