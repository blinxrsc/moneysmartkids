import { useForm } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { date } from '../../Components/ui';

function PlanForm({ plan }) {
    const form = useForm({ name: plan.name, tagline: plan.tagline || '', price: (plan.price_cents / 100).toFixed(2), interval: plan.interval, max_children: plan.max_children, trial_days: plan.trial_days, features: plan.features || [], is_active: plan.is_active });
    return (
        <form className="rounded-2xl bg-slate-50 p-4" onSubmit={(e) => { e.preventDefault(); form.put(route('admin.plans.update', plan.id), { preserveScroll: true }); }}>
            <div className="grid gap-2 sm:grid-cols-2">
                <div><label className="label">Name</label><input className="input" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} /></div>
                <div><label className="label">Tagline</label><input className="input" value={form.data.tagline} onChange={(e) => form.setData('tagline', e.target.value)} /></div>
                <div><label className="label">Price (RM)</label><input className="input" type="number" step="0.01" value={form.data.price} onChange={(e) => form.setData('price', e.target.value)} /></div>
                <div><label className="label">Billed every</label><select className="input" value={form.data.interval} onChange={(e) => form.setData('interval', e.target.value)}><option value="month">month</option><option value="year">year</option></select></div>
                <div><label className="label">Trial days (free plan)</label><input className="input" type="number" value={form.data.trial_days} onChange={(e) => form.setData('trial_days', e.target.value)} /></div>
                <div className="sm:col-span-2"><label className="label">Features (one per line)</label><textarea className="input" rows="3" value={form.data.features.join('\n')} onChange={(e) => form.setData('features', e.target.value.split('\n').filter((x) => x.trim()))} /></div>
            </div>
            <div className="mt-3 flex items-center justify-between">
                <label className="flex items-center gap-2 font-bold"><input type="checkbox" checked={form.data.is_active} onChange={(e) => form.setData('is_active', e.target.checked)} /> On sale</label>
                <button className="btn-primary btn-sm" disabled={form.processing}>Save plan</button>
            </div>
        </form>
    );
}

export default function Settings({ settings, plans, goldPrices }) {
    const rules = useForm({ settings: Object.fromEntries(Object.entries(settings).map(([k, v]) => [k, v.value])) });
    const gold = useForm({ rm_per_gram: goldPrices[0]?.rm_per_gram || '' });
    return (
        <AdminLayout title="Plans & rules">
            <div className="grid gap-6 xl:grid-cols-2">
                <div className="space-y-6">
                <section className="card">
                    <h2 className="mb-1 text-2xl font-extrabold">💳 Billing rules</h2>
                    <p className="mb-4 text-sm text-slate-500">If a plan isn't paid by its end date, the child keeps learning for the grace period, then access stops until it is paid. Saved cards are retried once a day, up to 3 times.</p>
                    <form onSubmit={(e) => { e.preventDefault(); rules.put(route('admin.settings.update'), { preserveScroll: true }); }}>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {Object.entries(settings).filter(([, v]) => v.group === 'billing').map(([k, v]) => (
                                <div key={k}><label className="label normal-case tracking-normal">{v.label}</label>
                                    <input className="input" type="number" min="0" value={rules.data.settings[k]} onChange={(e) => rules.setData('settings', { ...rules.data.settings, [k]: e.target.value })} /></div>
                            ))}
                        </div>
                        {rules.errors['settings.grace_days'] && <p className="mt-2 text-sm font-bold text-rose-500">{rules.errors['settings.grace_days']}</p>}
                        <button className="btn-primary mt-4" disabled={rules.processing}>Save billing rules</button>
                    </form>
                </section>
                <section className="card">
                    <h2 className="mb-1 text-2xl font-extrabold">🪙 Bonus Points rules</h2>
                    <p className="mb-4 text-sm text-slate-500">Changes apply from now on. Points already earned are not changed.</p>
                    <form onSubmit={(e) => { e.preventDefault(); rules.put(route('admin.settings.update'), { preserveScroll: true }); }}>
                        <div className="grid gap-3 sm:grid-cols-2">
                            {Object.entries(settings).filter(([, v]) => v.group !== 'billing').map(([k, v]) => (
                                <div key={k}><label className="label normal-case tracking-normal">{v.label}</label>
                                    <input className="input" type="number" value={rules.data.settings[k]} onChange={(e) => rules.setData('settings', { ...rules.data.settings, [k]: e.target.value })} /></div>
                            ))}
                        </div>
                        <button className="btn-primary mt-4" disabled={rules.processing}>Save rules</button>
                    </form>
                </section>
                </div>
                <div className="space-y-6">
                    <section className="card">
                        <h2 className="mb-3 text-2xl font-extrabold">🥇 Gold price</h2>
                        <form className="flex gap-2" onSubmit={(e) => { e.preventDefault(); gold.post(route('admin.gold'), { preserveScroll: true }); }}>
                            <input className="input" type="number" step="0.01" placeholder="RM per gram" value={gold.data.rm_per_gram} onChange={(e) => gold.setData('rm_per_gram', e.target.value)} />
                            <button className="btn-coin btn-sm shrink-0">Set today's price</button>
                        </form>
                        <p className="mt-2 text-sm text-slate-500">Use your gold partner's buy price. Gold rewards are converted at the price on the day the parent approves.</p>
                        <ul className="mt-3 text-sm">{goldPrices.map((g) => <li key={g.id} className="flex justify-between border-t py-1"><span>{date(g.price_date)}</span><b>RM{Number(g.rm_per_gram).toFixed(2)}/g</b></li>)}</ul>
                    </section>
                    <section className="card">
                        <h2 className="mb-1 text-2xl font-extrabold">⭐ Subscription plans</h2>
                        <p className="mb-3 text-sm text-slate-500">Prices are per child. A new price applies to new payments and the next renewal. A plan priced RM0 is a free trial (one per child).</p>
                        <div className="space-y-4">{plans.map((p) => <PlanForm key={p.id} plan={p} />)}</div>
                    </section>
                </div>
            </div>
        </AdminLayout>
    );
}
