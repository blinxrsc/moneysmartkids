import { useState } from 'react';
import { motion } from 'framer-motion';
import { GameHeader, Result } from './shared';

/** Each day you get a coin: plant it (it grows into 3 coins after a few days) or spend it on a treat. */
export default function PiggyGarden({ config, onFinish }) {
    const days = config.days || 7;
    const growDays = config.grow_days || 3;
    const [day, setDay] = useState(1);
    const [seeds, setSeeds] = useState([]); // planted day numbers
    const [treats, setTreats] = useState(0);
    const [harvest, setHarvest] = useState(0);
    const [choiceMade, setChoiceMade] = useState(false);

    const nextDay = () => {
        const ripe = seeds.filter((d) => day + 1 - d >= growDays);
        setHarvest((h) => h + ripe.length * 3);
        setSeeds((s) => s.filter((d) => day + 1 - d < growDays));
        setDay((d) => d + 1);
        setChoiceMade(false);
    };

    if (day > days) {
        const leftover = seeds.length; // still growing: each worth 1 coin
        const totalCoins = harvest + leftover;
        const best = days * 3 - (growDays - 1) * 2; // planting every day
        const score = Math.min(100, Math.round((totalCoins / Math.max(1, best)) * 100));
        return (
            <Result score={score} onFinish={onFinish}>
                <p className="mt-2 text-slate-600">You ate {treats} treat{treats === 1 ? '' : 's'} 🍭 and grew <b>{totalCoins} coins</b> 🪙.</p>
                <p className="text-slate-600">Waiting turned 1 coin into 3. That's the power of saving!</p>
            </Result>
        );
    }

    return (
        <div>
            <GameHeader title="🌱 Money Garden" progress={`Day ${day}/${days}`} score={harvest} />
            <div className="mb-4 rounded-3xl bg-gradient-to-b from-sky-200 to-emerald-200 p-4">
                <div className="flex min-h-28 flex-wrap items-end justify-center gap-3">
                    {seeds.length === 0 && <div className="py-8 font-bold text-emerald-800">Your garden is empty. Plant a coin! 🌱</div>}
                    {seeds.map((d, k) => {
                        const age = day - d;
                        const stage = age >= growDays - 1 ? '🌳' : age >= 1 ? '🌿' : '🌱';
                        return <motion.span key={k} initial={{ scale: 0 }} animate={{ scale: 1 + age * 0.25 }} className="text-4xl">{stage}</motion.span>;
                    })}
                </div>
                <div className="mt-2 flex justify-between font-bold text-emerald-900">
                    <span>🪙 Harvested: {harvest}</span><span>🍭 Treats: {treats}</span>
                </div>
            </div>
            {!choiceMade ? (
                <>
                    <p className="mb-3 text-center text-lg font-bold">You found a coin today! What will you do?</p>
                    <div className="grid grid-cols-2 gap-4">
                        <button className="btn-primary" onClick={() => { setSeeds((s) => [...s, day]); setChoiceMade(true); }}>🌱 Plant it<br /><span className="text-sm">grows into 3 in {growDays} days</span></button>
                        <button className="btn-berry" onClick={() => { setTreats((t) => t + 1); setChoiceMade(true); }}>🍭 Buy a treat<br /><span className="text-sm">yummy now</span></button>
                    </div>
                </>
            ) : (
                <button className="btn-sky w-full" onClick={nextDay}>Sleep until tomorrow 🌙</button>
            )}
        </div>
    );
}
