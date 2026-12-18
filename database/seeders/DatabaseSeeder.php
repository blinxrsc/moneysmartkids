<?php

namespace Database\Seeders;

use App\Models\Child;
use App\Models\GoldPrice;
use App\Models\Plan;
use App\Models\User;
use App\Services\PointsService;
use App\Services\SubscriptionService;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(ModuleSeeder::class);

        // Prices are placeholders: change them in Admin → Plans.
        $plans = [
            ['slug' => 'trial', 'name' => 'Free Trial', 'tagline' => 'Try everything for 14 days', 'price_cents' => 0, 'interval' => 'month', 'max_children' => 1, 'trial_days' => 14, 'sort' => 0,
                'features' => ['1 child', 'All 9 modules', 'Bonus Points wallet', 'Rewards unlock after you subscribe']],
            ['slug' => 'family', 'name' => 'Family', 'tagline' => 'For most families', 'price_cents' => 2990, 'interval' => 'month', 'max_children' => 3, 'trial_days' => 0, 'sort' => 1,
                'features' => ['Up to 3 children', 'All 9 modules + new content', 'Bonus Points: cash, gold & vouchers', 'Parent approvals & reports']],
            ['slug' => 'family-yearly', 'name' => 'Family Yearly', 'tagline' => '2 months free', 'price_cents' => 29900, 'interval' => 'year', 'max_children' => 3, 'trial_days' => 0, 'sort' => 2,
                'features' => ['Everything in Family', 'Pay once a year', 'Save RM59.80']],
            ['slug' => 'big-family', 'name' => 'Big Family', 'tagline' => 'For bigger crews', 'price_cents' => 4990, 'interval' => 'month', 'max_children' => 6, 'trial_days' => 0, 'sort' => 3,
                'features' => ['Up to 6 children', 'Everything in Family', 'Priority support']],
        ];
        foreach ($plans as $p) {
            Plan::updateOrCreate(['slug' => $p['slug']], $p);
        }

        // Sample gold price — the admin updates it from Admin → Gold price.
        GoldPrice::updateOrCreate(['price_date' => today()], ['rm_per_gram' => 500.00]);

        $this->call(CentreSeeder::class);

        User::updateOrCreate(['email' => 'admin@moneysmartkids.test'], ['name' => 'Program Admin', 'password' => 'password', 'role' => 'admin']);

        // Demo family so the app has something to show.
        $parent = User::updateOrCreate(['email' => 'parent@moneysmartkids.test'], ['name' => 'Demo Parent', 'password' => 'password', 'role' => 'parent']);
        if (! $parent->subscriptions()->exists()) {
            $parent->subscriptions()->create(['plan_id' => Plan::where('slug', 'family')->value('id'), 'status' => 'active', 'current_period_end' => now()->addMonth()]);
        }
        if (! $parent->children()->exists()) {
            $points = app(PointsService::class);
            $aina = $parent->children()->create(['name' => 'Aina', 'age' => 9, 'avatar' => '🐱', 'access_code' => 'AIN-A01', 'xp' => 0]);
            $parent->children()->create(['name' => 'Danial', 'age' => 12, 'avatar' => '🦊', 'access_code' => 'DAN-12X', 'xp' => 0, 'owned_avatars' => ['🦊']]);
            $points->credit($aina, 'pocket', 250, 'module', 'Welcome bonus (demo)');
            $points->credit($aina, 'vault', 1200, 'module', 'Saved points (demo)');
            $aina->update(['xp' => 1450]);
        }
    }
}
