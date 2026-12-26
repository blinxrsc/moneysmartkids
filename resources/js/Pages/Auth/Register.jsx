import { Link, useForm } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Mubin, Pop } from '../../Components/ui';

export default function Register({ centres = [] }) {
    const form = useForm({ name: '', email: '', phone: '', centre_id: '', password: '', password_confirmation: '', consent: false });
    const byState = centres.reduce((acc, c) => { (acc[c.state || 'Other'] ||= []).push(c); return acc; }, {});
    const field = (key, label, type = 'text', auto) => (
        <div className="mb-4">
            <label className="label" htmlFor={key}>{label}</label>
            <input id={key} type={type} className="input" value={form.data[key]} onChange={(e) => form.setData(key, e.target.value)} autoComplete={auto} />
            {form.errors[key] && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors[key]}</p>}
        </div>
    );
    return (
        <PublicLayout title="Create parent account">
            <div className="grid items-center gap-10 py-6 md:grid-cols-2">
                <div className="text-center md:text-left">
                    <h1 className="text-5xl font-extrabold">Join the <span className="text-brand-500">adventure</span>!</h1>
                    <p className="mt-3 text-lg text-slate-600">Create your parent account, start a 14-day free trial, then add your kids. You approve every reward.</p>
                    <Mubin size={240} className="mx-auto mt-6 md:mx-0" bubble="Welcome aboard!" />
                </div>
                <Pop className="card">
                    <form onSubmit={(e) => { e.preventDefault(); form.post(route('register')); }}>
                        {field('name', 'Your name', 'text', 'name')}
                        {field('email', 'Email', 'email', 'email')}
                        {field('phone', 'Mobile number', 'tel', 'tel')}
                        {centres.length > 0 && (
                            <div className="mb-4">
                                <label className="label" htmlFor="centre_id">Your Money Smart Kids centre</label>
                                <select id="centre_id" className="input" value={form.data.centre_id} onChange={(e) => form.setData('centre_id', e.target.value)}>
                                    <option value="">Choose the centre near you…</option>
                                    {Object.entries(byState).map(([state, list]) => (
                                        <optgroup key={state} label={state}>
                                            {list.map((c) => <option key={c.id} value={c.id}>{c.name}{c.city ? ` · ${c.city}` : ''}</option>)}
                                        </optgroup>
                                    ))}
                                </select>
                                {form.errors.centre_id && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors.centre_id}</p>}
                            </div>
                        )}
                        {field('password', 'Password', 'password', 'new-password')}
                        {field('password_confirmation', 'Confirm password', 'password', 'new-password')}
                        <label className="flex items-start gap-3 text-sm text-slate-600">
                            <input type="checkbox" className="mt-1 h-5 w-5 accent-emerald-500" checked={form.data.consent} onChange={(e) => form.setData('consent', e.target.checked)} />
                            <span>I am the parent or guardian. I agree to the terms and the privacy notice, and consent to Money Smart Kids and my child's centre keeping my details and my children's names, dates of birth and learning progress under the PDPA.</span>
                        </label>
                        {form.errors.consent && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors.consent}</p>}
                        <button className="btn-primary mt-6 w-full" disabled={form.processing}>Create account 🎉</button>
                        <p className="mt-4 text-center text-slate-600">Already a member? <Link href={route('login')} className="font-bold text-sky-600">Log in</Link></p>
                    </form>
                </Pop>
            </div>
        </PublicLayout>
    );
}
