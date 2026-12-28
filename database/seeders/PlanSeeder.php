<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/**
 * URS FR-005 parent packages, priced per child. Safe to run again: it updates the two
 * plans and switches off the older family plans (existing subscribers keep them until
 * they end). HQ can change prices and text later in Admin → Plans & rules.
 */
class PlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = [
            ['slug' => 'monthly', 'name' => 'Monthly', 'tagline' => 'Per child, renews every month', 'price_cents' => 12000, 'interval' => 'month', 'max_children' => 1, 'trial_days' => 0, 'sort' => 1, 'is_active' => true,
                'features' => ['All learning modules for the child\'s age group', 'Monthly class at your centre + live online class', 'Bonus Points wallet and rewards', 'Cancel any time']],
            ['slug' => 'annual', 'name' => 'Annual', 'tagline' => 'Per child, pay once a year', 'price_cents' => 120000, 'interval' => 'year', 'max_children' => 1, 'trial_days' => 0, 'sort' => 2, 'is_active' => true,
                'features' => ['Everything in Monthly', '12 months for the price of 10', 'One payment a year']],
        ];
        foreach ($plans as $p) {
            Plan::updateOrCreate(['slug' => $p['slug']], $p);
        }
        // Free trial kept but off; HQ can switch it on (one trial per child).
        Plan::updateOrCreate(['slug' => 'trial'], ['name' => 'Free Trial', 'tagline' => 'Try it for 14 days', 'price_cents' => 0, 'interval' => 'month', 'max_children' => 1, 'trial_days' => 14, 'sort' => 0, 'is_active' => false,
            'features' => ['One trial per child', 'All learning for 14 days']]);
        Plan::whereNotIn('slug', ['monthly', 'annual', 'trial'])->update(['is_active' => false]);
    }
}
