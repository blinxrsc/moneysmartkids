import { Head, Link, router } from '@inertiajs/react';
import { Flash, Logo } from '../Components/ui';

const nav = [
    ['admin.dashboard', '📊', 'Overview'],
    ['admin.modules', '📚', 'Modules & content'],
    ['admin.redemptions', '💸', 'Payouts'],
    ['admin.parents', '👨‍👩‍👧', 'Families'],
    ['admin.settings', '⚙️', 'Plans & rules'],
];

export default function AdminLayout({ title, children }) {
    return (
        <div className="min-h-screen bg-slate-50 lg:flex">
            <Head title={title} />
            <Flash />
            <aside className="bg-slate-900 text-white lg:fixed lg:inset-y-0 lg:w-64">
                <div className="p-5"><Logo light /><div className="mt-2 text-xs font-extrabold uppercase tracking-widest text-slate-400">Admin</div></div>
                <nav className="flex gap-1 overflow-x-auto px-3 pb-4 lg:flex-col">
                    {nav.map(([name, emoji, label]) => (
                        <Link key={name} href={route(name)} className={`flex shrink-0 items-center gap-3 rounded-xl px-4 py-2.5 font-bold ${route().current(name + '*') ? 'bg-white/15' : 'text-slate-300 hover:bg-white/10'}`}>
                            <span>{emoji}</span>{label}
                        </Link>
                    ))}
                    <button onClick={() => router.post(route('logout'))} className="flex shrink-0 items-center gap-3 rounded-xl px-4 py-2.5 text-left font-bold text-slate-300 hover:bg-white/10"><span>🚪</span>Log out</button>
                </nav>
            </aside>
            <main className="flex-1 p-5 lg:ml-64 lg:p-10">
                <h1 className="mb-6 text-3xl font-extrabold">{title}</h1>
                {children}
            </main>
        </div>
    );
}
