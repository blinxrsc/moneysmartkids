import { Link } from '@inertiajs/react';
import AdminLayout from '../../Layouts/AdminLayout';
import { rm, Stat } from '../../Components/ui';

export default function Dashboard({ stats, pointsPerRm }) {
    return (
        <AdminLayout title="Overview">
            <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <Stat label="Parents" value={stats.parents} emoji="👨‍👩‍👧" tone="sky" />
                <Stat label="Children" value={stats.children} emoji="🧒" tone="grape" />
                <Stat label="Paid subscriptions" value={stats.active_subscriptions} sub={`${stats.trials} on trial`} emoji="⭐" tone="brand" />
                <Stat label="Revenue this month" value={rm(stats.revenue_month)} emoji="💰" tone="coin" />
                <Stat label="Modules completed" value={stats.modules_completed} emoji="📚" tone="sky" />
                <Stat label="Points outstanding" value={stats.points_outstanding.toLocaleString()} sub={`up to ${rm(stats.points_outstanding / pointsPerRm)} if all redeemed`} emoji="🪙" tone="berry" />
                <Stat label="To pay out" value={stats.to_pay_out} sub={rm(stats.to_pay_out_rm)} emoji="💸" tone="coin" />
                <Stat label="Paid out so far" value={rm(stats.paid_out_rm)} emoji="✅" tone="brand" />
            </div>
            {stats.to_pay_out > 0 && (
                <div className="card mt-6 flex items-center justify-between">
                    <span className="font-bold">{stats.to_pay_out} approved rewards are waiting to be paid out.</span>
                    <Link href={route('admin.redemptions')} className="btn-primary btn-sm">Open payouts</Link>
                </div>
            )}
        </AdminLayout>
    );
}
