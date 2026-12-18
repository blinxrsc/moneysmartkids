import { useState } from 'react';
import { motion } from 'framer-motion';
import { GameHeader, Result } from './shared';

/** Buy ingredients, set a price, check the weather — and try to make a profit over 5 days. */
export default function KuihStall({ config, onFinish }) {
    const days = config.days || 5;
    const cost = config.cost_per_kuih || 0.5;
    const weather = config.weather || [];
    const [day, setDay] = useState(1);
    const [cash, setCash] = useState(config.start_cash || 20);
    const [make, setMake] = useState(20);
    const [price, setPrice] = useState(1);
    const [report, setReport] = useState(null);
    const [profitDays, setProfitDays] = useState(0);
    const start = config.start_cash || 20;

    const w = weather[(day - 1) % Math.max(1, weather.length)] || { emoji: '☀️', type: 'sunny', demand: 25 };
    const maxMake = Math.floor(cash / cost);

    const open = () => {
        const priceFactor = Math.max(0, 1.6 - price * 0.6); // higher price, fewer buyers
        const buyers = Math.round(w.demand * priceFactor);
        const sold = Math.min(make, buyers);
        const spent = +(make * cost).toFixed(2);
        const earned = +(sold * price).toFixed(2);
        const profit = +(earned - spent).toFixed(2);
        setCash((c) => +(c - spent + earned).toFixed(2));
        if (profit > 0) setProfitDays((p) => p + 1);
        setReport({ sold, made: make, spent, earned, profit, wasted: make - sold, missed: Math.max(0, buyers - make) });
    };

    if (day > days) {
        const gain = cash - start;
        const score = Math.max(0, Math.min(100, Math.round(40 + gain * 3 + profitDays * 6)));
        return <Result score={score} onFinish={onFinish}><p className="mt-2 text-slate-600">You started with RM{start} and ended with <b>RM{cash.toFixed(2)}</b> ({gain >= 0 ? 'profit' : 'loss'} RM{Math.abs(gain).toFixed(2)}).</p></Result>;
    }

    return (
        <div>
            <GameHeader title="🧁 Kuih Stall Tycoon" progress={`Day ${day}/${days}`} score={`RM${cash.toFixed(2)}`} />
            <motion.div key={day} initial={{ opacity: 0, y: -10 }} animate={{ opacity: 1, y: 0 }} className="mb-4 flex items-center gap-4 rounded-3xl bg-gradient-to-r from-sky-100 to-amber-100 p-4">
                <span className="text-6xl">{w.emoji}</span>
                <div><div className="font-display text-2xl font-extrabold capitalize">{w.type} day</div><div className="font-semibold text-slate-600">About {w.demand} hungry customers if the price is RM1</div></div>
            </motion.div>
            {!report ? (
                <div className="space-y-4 rounded-3xl bg-white p-4 shadow-soft">
                    <div>
                        <div className="flex justify-between font-bold"><span>🧁 Kuih to make (cost {cost * 100} sen each)</span><span>{make}</span></div>
                        <input type="range" min="0" max={Math.max(0, maxMake)} value={Math.min(make, maxMake)} onChange={(e) => setMake(Number(e.target.value))} className="w-full accent-amber-500" />
                        <div className="text-sm text-slate-500">Cost: RM{(make * cost).toFixed(2)} of your RM{cash.toFixed(2)}</div>
                    </div>
                    <div>
                        <div className="flex justify-between font-bold"><span>🏷️ Price per kuih</span><span>RM{price.toFixed(2)}</span></div>
                        <input type="range" min="0.5" max="2.5" step="0.1" value={price} onChange={(e) => setPrice(Number(e.target.value))} className="w-full accent-emerald-500" />
                        <div className="text-sm text-slate-500">Higher price = more money each, but fewer buyers.</div>
                    </div>
                    <button className="btn-coin w-full" disabled={make > maxMake} onClick={open}>Open the stall! 🏪</button>
                </div>
            ) : (
                <motion.div initial={{ scale: 0.9 }} animate={{ scale: 1 }} className="rounded-3xl bg-white p-5 text-center shadow-soft">
                    <div className="text-5xl">{report.profit > 0 ? '🤑' : '😬'}</div>
                    <div className="mt-2 grid grid-cols-3 gap-2 font-bold">
                        <div className="rounded-xl bg-sky-50 p-2">Sold<br />{report.sold}/{report.made}</div>
                        <div className="rounded-xl bg-amber-50 p-2">Earned<br />RM{report.earned.toFixed(2)}</div>
                        <div className={`rounded-xl p-2 ${report.profit > 0 ? 'bg-emerald-100' : 'bg-rose-100'}`}>{report.profit >= 0 ? 'Profit' : 'Loss'}<br />RM{Math.abs(report.profit).toFixed(2)}</div>
                    </div>
                    {report.wasted > 0 && <p className="mt-3 text-slate-600">{report.wasted} kuih were left over. Make fewer next time?</p>}
                    {report.missed > 0 && <p className="mt-3 text-slate-600">{report.missed} customers left hungry — you could make more!</p>}
                    <button className="btn-sky mt-4 w-full" onClick={() => { setReport(null); setDay((d) => d + 1); }}>Next day ➡</button>
                </motion.div>
            )}
        </div>
    );
}
