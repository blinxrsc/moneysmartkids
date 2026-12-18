import { Link } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';

export default function Modules({ modules }) {
    return (
        <AdminLayout title="Modules & content">
            <p className="mb-4 text-slate-600">Edit each module's text, Bonus Points and quiz, and upload videos, images or PDF worksheets.</p>
            <div className="card overflow-x-auto p-0">
                <table className="w-full text-left">
                    <thead className="bg-slate-50 text-sm text-slate-500"><tr><th className="p-3">#</th><th>Module</th><th>Tier</th><th>Ages</th><th>BP</th><th>Lessons</th><th>Quiz</th><th>Status</th><th /></tr></thead>
                    <tbody>
                        {modules.map((m) => (
                            <tr key={m.id} className="border-t">
                                <td className="p-3 font-bold">{m.number}</td>
                                <td className="font-bold">{m.emoji} {m.title}</td>
                                <td className="capitalize">{m.tier}</td>
                                <td>{m.age_min}–{m.age_max}</td>
                                <td>{m.bonus_points}</td>
                                <td>{m.lessons_count}</td>
                                <td>{m.questions_count}</td>
                                <td>{m.is_published ? <span className="chip bg-emerald-100 text-emerald-700">Live</span> : <span className="chip bg-slate-100">Hidden</span>}</td>
                                <td className="p-3 text-right"><Link href={route('admin.modules.edit', m.id)} className="btn-ghost btn-sm">Edit</Link></td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </AdminLayout>
    );
}
