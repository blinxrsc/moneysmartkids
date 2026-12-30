/** A live class as parents, children and staff see it (URS FR-019, FR-021). */
const TZ = 'Asia/Kuala_Lumpur';
export const classTime = (iso, opts = {}) => new Date(iso).toLocaleString('en-MY', { timeZone: TZ, weekday: 'short', day: 'numeric', month: 'short', hour: 'numeric', minute: '2-digit', ...opts });
export const PROVIDER_EMOJI = { google_meet: '🎥', zoom: '📹', teams: '💼', other: '🔗' };

export function JoinButton({ s, big = false }) {
    if (s.status === 'cancelled') return <span className="chip bg-rose-100 text-rose-700">Cancelled{s.cancel_reason ? `: ${s.cancel_reason}` : ''}</span>;
    if (s.joinable && s.meeting_url) {
        return <a href={s.meeting_url} target="_blank" rel="noopener noreferrer" className={big ? 'btn-coin' : 'btn-primary btn-sm'}>{PROVIDER_EMOJI[s.provider]} Join the live class</a>;
    }
    const soon = new Date(s.starts_at) - Date.now();
    return <span className="text-sm font-bold text-slate-500">{s.has_link ? (soon > 0 ? 'Join button opens 15 minutes before' : 'This class has ended') : 'The link will be added soon'}</span>;
}

export default function LiveClassCard({ s, showChildren = true }) {
    const waitlisted = s.children?.every((c) => c.place === 'waitlist');
    return (
        <div className={`rounded-2xl p-4 ${s.status === 'cancelled' ? 'bg-rose-50' : 'bg-violet-50'}`}>
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div>
                    <div className="text-xs font-extrabold uppercase text-violet-600">💬 Live online class{s.module ? ` · Month ${s.module.sequence}` : ''}</div>
                    <div className="font-display text-lg font-extrabold">{s.module?.emoji} {s.title}</div>
                    <div className="text-sm font-bold text-slate-700">{classTime(s.starts_at)} · {s.duration_minutes} min{s.trainer ? ` · with ${s.trainer.name}` : ''}</div>
                    {showChildren && s.children?.length > 0 && (
                        <div className="mt-1 flex flex-wrap gap-1">{s.children.map((c) => <span key={c.id} className={`chip ${c.place === 'waitlist' ? 'bg-amber-100 text-amber-800' : 'bg-white text-slate-700'}`}>{c.avatar} {c.name}{c.place === 'waitlist' ? ' · waitlist' : ''}</span>)}</div>
                    )}
                </div>
                <div className="flex flex-col items-end gap-2">
                    {waitlisted ? <span className="text-sm font-bold text-amber-700">On the waitlist: we'll add the link if a place opens</span> : <JoinButton s={s} />}
                    {s.ics_url && s.status !== 'cancelled' && !waitlisted && <a href={s.ics_url} className="text-xs font-bold text-sky-600">📅 Add to calendar</a>}
                </div>
            </div>
            {s.notes && <p className="mt-2 text-sm text-slate-600">{s.notes}</p>}
        </div>
    );
}
