import { Head, Link, usePage } from '@inertiajs/react';
import { FloatingBg, Flash, Logo, Wordmark } from '../Components/ui';

export default function PublicLayout({ title, children }) {
    const { auth } = usePage().props;
    return (
        <div className="min-h-screen">
            <Head title={title} />
            <FloatingBg />
            <Flash />
            <header className="relative z-10 mx-auto flex max-w-6xl items-center justify-between px-5 py-5">
                <Link href={route('home')}><Logo /></Link>
                <nav className="flex items-center gap-2 sm:gap-3">
                    <Link href={route('pricing')} className="hidden font-bold text-slate-600 hover:text-brand-600 sm:block">Pricing</Link>
                    {auth.user ? (
                        <Link href={auth.user.role === 'admin' ? route('admin.dashboard') : route('parent.dashboard')} className="btn-primary btn-sm">My dashboard</Link>
                    ) : (
                        <>
                            <Link href={route('login', { as: 'kid' })} className="btn-coin btn-sm">🎮 Kids</Link>
                            <Link href={route('login')} className="btn-ghost btn-sm">Parents</Link>
                        </>
                    )}
                </nav>
            </header>
            <main className="relative z-10 mx-auto max-w-6xl px-5 pb-16">{children}</main>
            <footer className="relative z-10 bg-slate-950 py-8 text-center text-sm text-slate-400">
                <Wordmark className="mx-auto h-28" />
                <div className="mt-3">© {new Date().getFullYear()} Money Smart Kids · Saving & investing adventures for kids aged 5–13</div>
            </footer>
        </div>
    );
}
