/** FR-004 child profile fields: name, date of birth (sets age group), gender, centre. */

const TIERS = { little: ['🐣', 'Little Savers', '5–7'], smart: ['🛒', 'Smart Spenders', '8–10'], young: ['📈', 'Young Investors', '11–13'] };

export function ageFrom(dob) {
    if (!dob) return null;
    const d = new Date(dob + 'T00:00:00');
    const now = new Date();
    let age = now.getFullYear() - d.getFullYear();
    if (now.getMonth() < d.getMonth() || (now.getMonth() === d.getMonth() && now.getDate() < d.getDate())) age--;
    return age;
}

export const groupFor = (age) => (age === null ? null : age <= 7 ? 'little' : age <= 10 ? 'smart' : 'young');

const err = (form, k) => form.errors[k] && <p className="mt-1 text-sm font-bold text-rose-500">{form.errors[k]}</p>;

export default function ChildProfileFields({ form, centres }) {
    const age = ageFrom(form.data.dob);
    const group = age !== null && age >= 5 && age <= 13 ? groupFor(age) : null;
    const today = new Date();
    const iso = (y) => new Date(today.getFullYear() - y, today.getMonth(), today.getDate()).toISOString().slice(0, 10);
    return (
        <div className="space-y-4">
            <div>
                <label className="label">First name or nickname</label>
                <input className="input" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} />
                {err(form, 'name')}
            </div>
            <div className="grid gap-4 sm:grid-cols-2">
                <div>
                    <label className="label">Date of birth</label>
                    <input type="date" className="input" min={iso(14)} max={iso(5)} value={form.data.dob} onChange={(e) => form.setData('dob', e.target.value)} />
                    {err(form, 'dob')}
                </div>
                <div>
                    <label className="label">Boy or girl</label>
                    <div className="flex gap-2">
                        {[['male', '👦 Boy'], ['female', '👧 Girl']].map(([k, l]) => (
                            <button type="button" key={k} onClick={() => form.setData('gender', k)}
                                className={`flex-1 rounded-2xl border-4 py-2.5 font-bold ${form.data.gender === k ? 'border-sky-400 bg-sky-50' : 'border-slate-100'}`}>{l}</button>
                        ))}
                    </div>
                    {err(form, 'gender')}
                </div>
            </div>
            {age !== null && (
                <div className={`rounded-2xl p-3 text-sm font-bold ${group ? 'bg-emerald-50 text-emerald-800' : 'bg-rose-50 text-rose-700'}`}>
                    {group ? `${TIERS[group][0]} Age ${age} → ${TIERS[group][1]} (${TIERS[group][2]})` : 'Money Smart Kids is for children aged 5 to 13.'}
                </div>
            )}
            <div>
                <label className="label">Centre</label>
                <select className="input" value={form.data.centre_id ?? ''} onChange={(e) => form.setData('centre_id', e.target.value)}>
                    <option value="">Choose a centre…</option>
                    {centres.map((c) => <option key={c.id} value={c.id}>{c.name}{c.city ? ` · ${c.city}` : ''}</option>)}
                </select>
                {err(form, 'centre_id')}
            </div>
        </div>
    );
}
