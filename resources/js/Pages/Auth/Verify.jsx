import { useState } from 'react';
import { router, useForm, usePage } from '@inertiajs/react';
import PublicLayout from '../../Layouts/PublicLayout';
import { Mubin, Pop } from '../../Components/ui';

function Channel({ channel, label, destination, verified, active, onPick }) {
    return (
        <button type="button" onClick={onPick} disabled={verified}
            className={`flex-1 rounded-2xl border-4 p-4 text-left transition ${active ? 'border-sky-400 bg-sky-50' : 'border-slate-100 bg-white'} disabled:opacity-60`}>
            <div className="text-2xl">{channel === 'email' ? '📧' : '📱'}</div>
            <div className="font-display text-lg font-extrabold">{label}</div>
            <div className="truncate text-sm text-slate-600">{destination || 'Not added'}</div>
            {verified && <div className="chip mt-2 bg-emerald-100 text-emerald-700">✓ Verified</div>}
        </button>
    );
}

export default function Verify({ email, phone, emailVerified, phoneVerified, testMode }) {
    const { flash } = usePage().props;
    const [channel, setChannel] = useState(flash?.codeSent || 'email');
    const [editPhone, setEditPhone] = useState(false);
    const send = useForm({ channel });
    const confirm = useForm({ channel, code: '' });
    const phoneForm = useForm({ phone: phone || '' });
    const sent = flash?.codeSent === channel;

    const sendCode = () => router.post(route('verify.send'), { channel }, { preserveScroll: true, onStart: () => confirm.clearErrors() });

    return (
        <PublicLayout title="Verify your account">
            <div className="grid items-center gap-10 py-6 md:grid-cols-2">
                <div className="text-center md:text-left">
                    <h1 className="text-4xl font-extrabold">One quick step ✅</h1>
                    <p className="mt-3 text-lg text-slate-600">Verify your email <b>or</b> your phone so we know it's really you. We'll send a 6-digit code.</p>
                    <Mubin size={200} className="mx-auto mt-6 md:mx-0" bubble="Almost there!" />
                </div>
                <Pop className="card">
                    <div className="flex gap-3">
                        <Channel channel="email" label="Email" destination={email} verified={emailVerified} active={channel === 'email'} onPick={() => setChannel('email')} />
                        <Channel channel="phone" label="Phone (SMS)" destination={phone} verified={phoneVerified} active={channel === 'phone'} onPick={() => setChannel('phone')} />
                    </div>

                    {channel === 'phone' && (
                        editPhone || !phone ? (
                            <form className="mt-4 flex gap-2" onSubmit={(e) => { e.preventDefault(); phoneForm.put(route('verify.phone'), { preserveScroll: true, onSuccess: () => setEditPhone(false) }); }}>
                                <input className="input" placeholder="012-345 6789" value={phoneForm.data.phone} onChange={(e) => phoneForm.setData('phone', e.target.value)} />
                                <button className="btn-ghost btn-sm shrink-0">Save</button>
                            </form>
                        ) : <button className="mt-3 text-sm font-bold text-sky-600" onClick={() => setEditPhone(true)}>Wrong number? Change it</button>
                    )}
                    {phoneForm.errors.phone && <p className="mt-1 text-sm font-bold text-rose-500">{phoneForm.errors.phone}</p>}

                    <button className="btn-sky mt-5 w-full" onClick={sendCode} disabled={send.processing || (channel === 'phone' && !phone)}>
                        {sent ? 'Send a new code' : `Send code to my ${channel === 'email' ? 'email' : 'phone'}`}
                    </button>

                    <form className="mt-5" onSubmit={(e) => { e.preventDefault(); confirm.transform((d) => ({ ...d, channel })); confirm.post(route('verify.confirm'), { preserveScroll: true }); }}>
                        <label className="label" htmlFor="code">6-digit code</label>
                        <input id="code" inputMode="numeric" maxLength={6} autoComplete="one-time-code" className="input text-center font-display text-3xl font-extrabold tracking-[0.5em]"
                            value={confirm.data.code} onChange={(e) => confirm.setData('code', e.target.value.replace(/\D/g, ''))} />
                        {confirm.errors.code && <p className="mt-2 font-bold text-rose-500">{confirm.errors.code}</p>}
                        <button className="btn-primary mt-4 w-full" disabled={confirm.data.code.length !== 6 || confirm.processing}>Verify</button>
                    </form>
                    <p className="mt-4 text-center text-sm text-slate-500">Codes expire after 10 minutes. Check your spam folder if the email doesn't arrive.</p>
                    {testMode && <p className="mt-2 rounded-xl bg-amber-50 p-2 text-center text-xs font-bold text-amber-700">Test mode is on: codes are also shown on screen.</p>}
                    <button className="mt-4 w-full text-sm font-bold text-slate-400" onClick={() => router.post(route('logout'))}>Log out</button>
                </Pop>
            </div>
        </PublicLayout>
    );
}
