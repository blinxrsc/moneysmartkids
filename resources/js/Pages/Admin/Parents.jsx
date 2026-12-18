import { Link } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';

export default function Parents({ parents }) {
    return (
        <AdminLayout title="Families">
            <div className="card overflow-x-auto p-0">
                <table className="w-full text-left">
                    <thead className="bg-slate-50 text-sm text-slate-500"><tr><th className="p-3">Parent</th><th>Contact</th><th>Plan</th><th>Status</th><th>Children</th><th>Joined</th></tr></thead>
                    <tbody>
                        {parents.data.map((p) => (
                            <tr key={p.id} className="border-t">
                                <td className="p-3 font-bold">{p.name}</td>
                                <td className="text-sm">{p.email}<br />{p.phone}</td>
                                <td>{p.plan || '—'}</td>
                                <td>{p.status ? <span className="chip bg-slate-100">{p.status}</span> : '—'}</td>
                                <td>{p.children.map((c) => `${c.avatar} ${c.name} (${c.age})`).join(', ')}</td>
                                <td className="text-sm">{p.joined}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <div className="mt-4 flex gap-2">
                {parents.links.map((l, i) => l.url && <Link key={i} href={l.url} className={`chip px-3 py-2 ${l.active ? 'bg-slate-900 text-white' : 'bg-white'}`} dangerouslySetInnerHTML={{ __html: l.label }} />)}
            </div>
        </AdminLayout>
    );
}
