/** Small building blocks for HQ, licensee and teacher screens. */

export const money = (n) => 'RM' + Number(n || 0).toLocaleString('en-MY', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
export const day = (iso) => (iso ? new Date(iso + (iso.length === 10 ? 'T00:00:00' : '')).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' }) : '—');

const CENTRE = {
    pending: ['Pending', 'bg-amber-100 text-amber-800'],
    active: ['Active', 'bg-emerald-100 text-emerald-800'],
    suspended: ['Suspended', 'bg-rose-100 text-rose-800'],
    terminated: ['Terminated', 'bg-slate-200 text-slate-700'],
    expired: ['Expired', 'bg-rose-100 text-rose-800'],
};
const FEE = {
    unpaid: ['Unpaid', 'bg-amber-100 text-amber-800'],
    overdue: ['Overdue', 'bg-rose-100 text-rose-800'],
    paid: ['Paid', 'bg-emerald-100 text-emerald-800'],
    cancelled: ['Cancelled', 'bg-slate-200 text-slate-600'],
};
const COHORT = {
    planned: ['Planned', 'bg-sky-100 text-sky-800'],
    active: ['Active', 'bg-emerald-100 text-emerald-800'],
    completed: ['Completed', 'bg-slate-200 text-slate-700'],
};

function Chip({ map, value }) {
    const [label, cls] = map[value] || [value, 'bg-slate-100'];
    return <span className={`chip ${cls}`}>{label}</span>;
}
export const CentreStatus = ({ status }) => <Chip map={CENTRE} value={status} />;
export const FeeStatus = ({ status }) => <Chip map={FEE} value={status} />;
export const CohortStatus = ({ status }) => <Chip map={COHORT} value={status} />;

export function Field({ label, error, children, hint, className = '' }) {
    return (
        <div className={className}>
            <label className="label">{label}</label>
            {children}
            {hint && <p className="mt-1 text-xs text-slate-500">{hint}</p>}
            {error && <p className="mt-1 text-sm font-bold text-rose-500">{error}</p>}
        </div>
    );
}

/** A labelled value for read-only detail lists. */
export function Detail({ label, children }) {
    return (
        <div>
            <dt className="text-xs font-extrabold uppercase tracking-wide text-slate-400">{label}</dt>
            <dd className="mt-0.5 font-semibold text-slate-800">{children || '—'}</dd>
        </div>
    );
}

/** Two-colour bar showing the HQ / centre royalty split. */
export function RoyaltyBar({ hq, centre }) {
    return (
        <div>
            <div className="flex h-4 overflow-hidden rounded-full">
                <div className="bg-blue-900" style={{ width: `${hq}%` }} />
                <div className="bg-amber-400" style={{ width: `${centre}%` }} />
            </div>
            <div className="mt-1 flex justify-between text-sm font-bold">
                <span className="text-blue-900">HQ {hq}%</span>
                <span className="text-amber-600">Centre {centre}%</span>
            </div>
        </div>
    );
}

export function FilterSelect({ value, onChange, options, all = 'All centres' }) {
    return (
        <select className="input w-auto py-2" value={value ?? ''} onChange={(e) => onChange(e.target.value || null)}>
            <option value="">{all}</option>
            {options.map((o) => <option key={o.id} value={o.id}>{o.code ? `${o.code} · ${o.name}` : o.name}</option>)}
        </select>
    );
}
