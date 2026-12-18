import { useForm } from '@inertiajs/react';
import StaffLayout from '../../Layouts/StaffLayout';
import { Field } from '../../Components/staff';

function PackageForm({ pkg }) {
    const form = useForm({
        name: pkg?.name ?? '', fee: pkg ? (pkg.fee_cents / 100).toFixed(2) : '', duration_months: pkg?.duration_months ?? 12,
        max_students: pkg?.max_students ?? '', description: pkg?.description ?? '', features: pkg?.features ?? [], is_active: pkg?.is_active ?? true,
    });
    const submit = (e) => {
        e.preventDefault();
        pkg ? form.put(route('admin.packages.update', pkg.id), { preserveScroll: true }) : form.post(route('admin.packages.store'), { preserveScroll: true, onSuccess: () => form.reset() });
    };
    const e = form.errors;
    return (
        <form onSubmit={submit} className="card">
            <div className="mb-3 flex items-center justify-between">
                <h2 className="text-xl font-extrabold">{pkg ? pkg.name : 'New package'}</h2>
                {pkg && <span className="chip bg-slate-100">{pkg.centres_count} {pkg.centres_count === 1 ? 'centre' : 'centres'}</span>}
            </div>
            <div className="grid gap-3 sm:grid-cols-2">
                <Field label="Name" error={e.name}><input className="input" value={form.data.name} onChange={(ev) => form.setData('name', ev.target.value)} /></Field>
                <Field label="Licence fee (RM)" error={e.fee}><input type="number" step="0.01" className="input" value={form.data.fee} onChange={(ev) => form.setData('fee', ev.target.value)} /></Field>
                <Field label="Licence length (months)" error={e.duration_months}><input type="number" className="input" value={form.data.duration_months} onChange={(ev) => form.setData('duration_months', ev.target.value)} /></Field>
                <Field label="Max students (empty = unlimited)" error={e.max_students}><input type="number" className="input" value={form.data.max_students ?? ''} onChange={(ev) => form.setData('max_students', ev.target.value)} /></Field>
                <Field label="Description" className="sm:col-span-2"><input className="input" value={form.data.description ?? ''} onChange={(ev) => form.setData('description', ev.target.value)} /></Field>
                <Field label="What's included (one per line)" className="sm:col-span-2">
                    <textarea className="input" rows="3" value={form.data.features.join('\n')} onChange={(ev) => form.setData('features', ev.target.value.split('\n').filter((x) => x.trim()))} />
                </Field>
            </div>
            <div className="mt-3 flex items-center justify-between">
                <label className="flex items-center gap-2 font-bold"><input type="checkbox" checked={form.data.is_active} onChange={(ev) => form.setData('is_active', ev.target.checked)} /> Available for new centres</label>
                <button className="btn-primary btn-sm" disabled={form.processing}>{pkg ? 'Save' : 'Add package'}</button>
            </div>
        </form>
    );
}

export default function LicencePackages({ packages }) {
    return (
        <StaffLayout title="Licence packages">
            <p className="mb-4 text-slate-600">The packages licensees buy. Changing a price only affects fees issued from now on.</p>
            <div className="grid gap-6 xl:grid-cols-2">
                {packages.map((p) => <PackageForm key={p.id} pkg={p} />)}
                <PackageForm />
            </div>
        </StaffLayout>
    );
}
