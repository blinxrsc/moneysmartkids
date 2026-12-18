import { Head, Link, router, usePage } from '@inertiajs/react';
import { FloatingBg, Flash, Logo } from '../Components/ui';

const nav = [
    ['parent.dashboard', '🏠', 'Family HQ'],
    ['parent.billing', '⭐', 'Plan & billing'],
];

export default function ParentLayout({ title, children }) {
    const { auth } = usePage().props;
    return (
        <div className="min-h-screen lg:flex">
            <Head title={title} />
            <FloatingBg items={['🪙', '⭐', '💰', '🌱']} />
            <Flash />
            <aside className="relative z-20 bg-gradient-to-b from-emerald-500 to-sky-500 text-white lg:fixed lg:inset-y-0 lg:w-64">
                <div className="flex items-center justify-between p-5 lg:block">
                    <Link href={route('home')}><Logo light /></Link>
                    <div className="mt-0 text-xs font-extrabold uppercase tracking-widest text-white/80 lg:mt-2">Parent Command Center</div>
                </div>
                <nav className="flex gap-2 overflow-x-auto px-4 pb-4 lg:flex-col lg:px-4">
                    {nav.map(([name, emoji, label]) => (
                        <Link key={name} href={route(name)}
                            className={`flex shrink-0 items-center gap-3 rounded-2xl px-4 py-3 font-display text-lg font-bold transition ${route().current(name) ? 'bg-white text-emerald-700 shadow-pop' : 'hover:bg-white/15'}`}>
                            <span>{emoji}</span>{label}
                        </Link>
                    ))}
                    <button onClick={() => router.post(route('logout'))} className="flex shrink-0 items-center gap-3 rounded-2xl px-4 py-3 text-left font-display text-lg font-bold hover:bg-white/15">
                        <span>🚪</span>Log out
                    </button>
                </nav>
                <div className="hidden px-6 pt-6 text-sm text-white/80 lg:block">Signed in as<br /><b className="text-white">{auth.user?.name}</b></div>
            </aside>
            <main className="relative z-10 flex-1 p-5 lg:ml-64 lg:p-10">{children}</main>
        </div>
    );
}
