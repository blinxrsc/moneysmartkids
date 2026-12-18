import { Link, useForm } from '@inertiajs/react';
import StaffLayout from '../../../Layouts/StaffLayout';
import { Field, money, RoyaltyBar } from '../../../Components/staff';

export default function Form({ centre, packages, owners, states }) {
    const editing = !!centre;
    const form = useForm({
        name: centre?.name ?? '', company_name: centre?.company_name ?? '', ssm_number: centre?.ssm_number ?? '',
        email: centre?.email ?? '', phone: centre?.phone ?? '', address: centre?.address ?? '', city: centre?.city ?? '', state: centre?.state ?? '',
        licence_package_id: centre?.licence_package_id ?? (packages[0]?.id || ''), licence_start: centre?.licence_start ?? '', licence_end: centre?.licence_end ?? '',
        royalty_hq_percent: centre?.royalty_hq_percent ?? 60,
        bank_name: centre?.bank_name ?? '', bank_account_name: centre?.bank_account_name ?? '', bank_account_number: '',
        notes: centre?.notes ?? '',
        owner_mode: editing ? 'existing' : 'new', owner_id: centre?.owner_id ?? '', owner_name: '', owner_email: '', owner_phone: '',
        issue_fee: true,
    });
    const e = form.errors;
    const input = (key, props = {}) => <input className="input" value={form.data[key] ?? ''} onChange={(ev) => form.setData(key, ev.target.value)} {...props} />;
    const submit = (ev) => {
        ev.preventDefault();
        editing ? form.put(route('admin.centres.update', centre.id)) : form.post(route('admin.centres.store'));
    };
    const pkg = packages.find((p) => String(p.id) === String(form.data.licence_package_id));

    return (
        <StaffLayout title={editing ? `Edit ${centre.code}` : 'New centre'}>
            <Link href={editing ? route('admin.centres.show', centre.id) : route('admin.centres.index')} className="font-bold text-sky-600">← Back</Link>
            <form onSubmit={submit} className="mt-4 space-y-6">
                <section className="card grid gap-4 md:grid-cols-2">
                    <h2 className="text-xl font-extrabold md:col-span-2">Centre details</h2>
                    <Field label="Centre name" error={e.name}>{input('name', { placeholder: 'e.g. Tadika Cerdik Bangsar' })}</Field>
                    <Field label="Company name" error={e.company_name}>{input('company_name')}</Field>
                    <Field label="SSM number" error={e.ssm_number}>{input('ssm_number')}</Field>
                    <Field label="Phone" error={e.phone}>{input('phone')}</Field>
                    <Field label="Email" error={e.email}>{input('email', { type: 'email' })}</Field>
                    <Field label="City" error={e.city}>{input('city')}</Field>
                    <Field label="Address" error={e.address} className="md:col-span-2"><textarea className="input" rows="2" value={form.data.address} onChange={(ev) => form.setData('address', ev.target.value)} /></Field>
                    <Field label="State" error={e.state}>
                        <select className="input" value={form.data.state} onChange={(ev) => form.setData('state', ev.target.value)}>
                            <option value="">Choose…</option>{states.map((s) => <option key={s}>{s}</option>)}
                        </select>
                    </Field>
                </section>

                <section className="card grid gap-4 md:grid-cols-2">
                    <h2 className="text-xl font-extrabold md:col-span-2">Licence</h2>
                    <Field label="Package" error={e.licence_package_id}>
                        <select className="input" value={form.data.licence_package_id} onChange={(ev) => form.setData('licence_package_id', ev.target.value)}>
                            <option value="">No package yet</option>
                            {packages.map((p) => <option key={p.id} value={p.id}>{p.name} · {money(p.fee_cents / 100)} · {p.duration_months} months</option>)}
                        </select>
                    </Field>
                    <div />
                    <Field label="Licence start" error={e.licence_start} hint={editing ? null : 'Leave empty to start the licence when the first fee is paid.'}>{input('licence_start', { type: 'date' })}</Field>
                    <Field label="Licence end" error={e.licence_end} hint={editing ? null : `Leave empty to set ${pkg ? pkg.duration_months + ' months' : 'it'} from the start date.`}>{input('licence_end', { type: 'date' })}</Field>
                    <Field label="Royalty to HQ (%)" error={e.royalty_hq_percent} hint="Share of each student's fee that goes to HQ. The rest goes to the centre.">
                        <input type="number" min="0" max="100" className="input" value={form.data.royalty_hq_percent} onChange={(ev) => form.setData('royalty_hq_percent', ev.target.value)} />
                    </Field>
                    <div className="self-end pb-2"><RoyaltyBar hq={Number(form.data.royalty_hq_percent) || 0} centre={100 - (Number(form.data.royalty_hq_percent) || 0)} /></div>
                    {!editing && pkg && (
                        <label className="flex items-center gap-3 font-bold md:col-span-2">
                            <input type="checkbox" className="h-5 w-5 accent-emerald-500" checked={form.data.issue_fee} onChange={(ev) => form.setData('issue_fee', ev.target.checked)} />
                            Issue the {money(pkg.fee_cents / 100)} licence fee now (due in 14 days)
                        </label>
                    )}
                </section>

                <section className="card grid gap-4 md:grid-cols-2">
                    <h2 className="text-xl font-extrabold md:col-span-2">Owner (licensee)</h2>
                    {!editing && (
                        <div className="flex flex-wrap gap-2 md:col-span-2">
                            {[['new', 'Create a new owner login'], ['existing', 'Choose an existing owner'], ['none', 'Add owner later']].map(([k, l]) => (
                                <button type="button" key={k} onClick={() => form.setData('owner_mode', k)} className={`chip px-4 py-2 text-sm ${form.data.owner_mode === k ? 'bg-slate-900 text-white' : 'bg-slate-100'}`}>{l}</button>
                            ))}
                        </div>
                    )}
                    {form.data.owner_mode === 'new' && !editing ? (
                        <>
                            <Field label="Owner name" error={e.owner_name}>{input('owner_name')}</Field>
                            <Field label="Owner email (their login)" error={e.owner_email}>{input('owner_email', { type: 'email' })}</Field>
                            <Field label="Owner phone" error={e.owner_phone}>{input('owner_phone')}</Field>
                            <p className="self-end pb-2 text-sm text-slate-500">A temporary password is shown once after saving. The owner must change it at first login.</p>
                        </>
                    ) : form.data.owner_mode !== 'none' && (
                        <Field label="Owner" error={e.owner_id}>
                            <select className="input" value={form.data.owner_id ?? ''} onChange={(ev) => form.setData('owner_id', ev.target.value)}>
                                <option value="">No owner</option>
                                {owners.map((o) => <option key={o.id} value={o.id}>{o.name} ({o.email})</option>)}
                            </select>
                        </Field>
                    )}
                </section>

                <section className="card grid gap-4 md:grid-cols-3">
                    <h2 className="text-xl font-extrabold md:col-span-3">Bank account for royalty settlement</h2>
                    <Field label="Bank" error={e.bank_name}>{input('bank_name', { placeholder: 'e.g. Maybank' })}</Field>
                    <Field label="Account holder" error={e.bank_account_name}>{input('bank_account_name')}</Field>
                    <Field label="Account number" error={e.bank_account_number} hint={centre?.bank_account_masked ? `Saved: ${centre.bank_account_masked}. Leave empty to keep it.` : 'Stored encrypted.'}>
                        {input('bank_account_number', { autoComplete: 'off' })}
                    </Field>
                </section>

                <section className="card">
                    <Field label="Internal notes (HQ only)" error={e.notes}><textarea className="input" rows="3" value={form.data.notes} onChange={(ev) => form.setData('notes', ev.target.value)} /></Field>
                </section>

                <button className="btn-primary" disabled={form.processing}>{editing ? 'Save centre' : 'Create centre'}</button>
            </form>
        </StaffLayout>
    );
}
