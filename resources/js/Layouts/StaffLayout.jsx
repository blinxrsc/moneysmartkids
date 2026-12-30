import { Head, Link, router, usePage } from '@inertiajs/react';
import { Flash, Logo, Modal } from '../Components/ui';
import { useEffect, useState } from 'react';

// Sidebar per role. Each item: [route name, active pattern, emoji, label]
const NAV = {
    admin: [
        ['admin.dashboard', 'admin.dashboard', '📊', 'Overview'],
        ['admin.centres.index', 'admin.centres.*', '🏫', 'Centres'],
        ['manage.teachers.index', 'manage.teachers.*', '👩‍🏫', 'Teachers'],
        ['manage.cohorts.index', 'manage.cohorts.*', '🗓️', 'Cohorts'],
        ['manage.students.index', 'manage.students.*', '🎒', 'Students'],
        ['admin.packages.index', 'admin.packages.*', '📦', 'Licence packages'],
        ['admin.modules', 'admin.modules*', '📚', 'Modules & content'],
        ['admin.redemptions', 'admin.redemptions*', '💸', 'Payouts'],
        ['live-classes.index', 'live-classes.*', '💬', 'Live classes'],
        ['admin.payments', 'admin.payments*', '🧾', 'Payments'],
        ['admin.parents', 'admin.parents', '👨‍👩‍👧', 'Families'],
        ['admin.settings', 'admin.settings', '⚙️', 'Plans & rules'],
    ],
    licensee: [
        ['centre.dashboard', 'centre.dashboard', '🏫', 'My centre'],
        ['manage.teachers.index', 'manage.teachers.*', '👩‍🏫', 'Teachers'],
        ['manage.cohorts.index', 'manage.cohorts.*', '🗓️', 'Cohorts'],
        ['manage.students.index', 'manage.students.*', '🎒', 'Students'],
    ],
    teacher: [['teacher.dashboard', 'teacher.dashboard', '🍎', 'My classes']],
    trainer: [['teacher.dashboard', 'teacher.dashboard', '🍎', 'My classes']],
    content: [['admin.modules', 'admin.modules*', '📚', 'Modules & content']],
};

const PORTAL = { admin: 'HQ Admin', licensee: 'Licensee portal', teacher: 'Teacher portal', trainer: 'Trainer portal', content: 'Content studio' };

/** Shows a new or reset temporary password once, so HQ / the licensee can hand it over. */
function TempPasswordModal() {
    const { flash } = usePage().props;
    const [data, setData] = useState(null);
    const [copied, setCopied] = useState(false);
    useEffect(() => { if (flash?.tempPassword) { setData(flash.tempPassword); setCopied(false); } }, [flash?.tempPassword]);
    const copy = () => {
        navigator.clipboard?.writeText(`Login: ${window.location.origin}/login\nEmail: ${data.email}\nTemporary password: ${data.password}`);
        setCopied(true);
    };
    return (
        <Modal open={!!data} onClose={() => setData(null)} title="Temporary password 🔑">
            {data && (
                <div>
                    <p className="text-slate-600">Share these login details with the user privately. This password is shown only once; they must change it when they first log in.</p>
                    <div className="mt-4 space-y-2 rounded-2xl bg-slate-50 p-4 font-mono">
                        <div><span className="text-slate-500">Email:</span> {data.email}</div>
                        <div><span className="text-slate-500">Password:</span> <b>{data.password}</b></div>
                    </div>
                    <div className="mt-4 flex gap-2">
                        <button className="btn-primary btn-sm" onClick={copy}>{copied ? 'Copied ✓' : 'Copy login details'}</button>
                        <button className="btn-ghost btn-sm" onClick={() => setData(null)}>Done</button>
                    </div>
                </div>
            )}
        </Modal>
    );
}

export default function StaffLayout({ title, actions, children }) {
    const { auth } = usePage().props;
    const role = auth.user?.role;
    const items = NAV[role] || [];
    return (
        <div className="min-h-screen bg-slate-50 lg:flex">
            <Head title={title} />
            <Flash />
            <TempPasswordModal />
            <aside className="bg-slate-900 text-white lg:fixed lg:inset-y-0 lg:flex lg:w-64 lg:flex-col">
                <div className="p-5"><Logo light /><div className="mt-2 text-xs font-extrabold uppercase tracking-widest text-slate-400">{PORTAL[role]}</div></div>
                <nav className="flex gap-1 overflow-x-auto px-3 pb-4 lg:flex-1 lg:flex-col lg:overflow-y-auto">
                    {items.map(([name, pattern, emoji, label]) => (
                        <Link key={name} href={route(name)} className={`flex shrink-0 items-center gap-3 rounded-xl px-4 py-2.5 font-bold ${route().current(pattern) ? 'bg-white/15' : 'text-slate-300 hover:bg-white/10'}`}>
                            <span>{emoji}</span>{label}
                        </Link>
                    ))}
                    <Link href={route('account.password')} className="flex shrink-0 items-center gap-3 rounded-xl px-4 py-2.5 font-bold text-slate-300 hover:bg-white/10"><span>🔒</span>Password</Link>
                    <button onClick={() => router.post(route('logout'))} className="flex shrink-0 items-center gap-3 rounded-xl px-4 py-2.5 text-left font-bold text-slate-300 hover:bg-white/10"><span>🚪</span>Log out</button>
                </nav>
                <div className="hidden px-6 pb-6 text-sm text-slate-400 lg:block">Signed in as<br /><b className="text-white">{auth.user?.name}</b><br />{auth.user?.role_label}</div>
            </aside>
            <main className="flex-1 p-5 lg:ml-64 lg:p-10">
                <div className="mb-6 flex flex-wrap items-center justify-between gap-3">
                    <h1 className="text-3xl font-extrabold">{title}</h1>
                    {actions}
                </div>
                {children}
            </main>
        </div>
    );
}
