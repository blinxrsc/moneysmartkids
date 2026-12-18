import { useForm, usePage } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import ParentLayout from '../../Layouts/ParentLayout';
import { Field } from '../../Components/staff';

export default function Password({ forced }) {
    const { auth } = usePage().props;
    const Layout = auth.user.role === 'parent' ? ParentLayout : StaffLayout;
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });
    return (
        <Layout title="Change password">
            <form className="card max-w-lg space-y-4" onSubmit={(e) => { e.preventDefault(); form.put(route('account.password.update')); }}>
                {forced && <p className="rounded-2xl bg-amber-50 p-3 font-bold text-amber-800">Welcome! Please replace your temporary password before you continue.</p>}
                <Field label={forced ? 'Temporary password' : 'Current password'} error={form.errors.current_password}>
                    <input type="password" className="input" autoComplete="current-password" value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} />
                </Field>
                <Field label="New password" error={form.errors.password} hint="At least 8 characters, with letters and numbers.">
                    <input type="password" className="input" autoComplete="new-password" value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} />
                </Field>
                <Field label="Confirm new password">
                    <input type="password" className="input" autoComplete="new-password" value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                </Field>
                <button className="btn-primary w-full" disabled={form.processing}>Save password</button>
            </form>
        </Layout>
    );
}
