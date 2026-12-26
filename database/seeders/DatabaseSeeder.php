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
        $demoCentre = \App\Models\Centre::where('code', 'MSK-0001')->first();
        $parent = User::updateOrCreate(['email' => 'parent@moneysmartkids.test'], ['name' => 'Demo Parent', 'password' => 'password', 'role' => 'parent', 'phone' => '012-3456789', 'centre_id' => $demoCentre?->id]);
        $parent->forceFill(['email_verified_at' => now(), 'consent_version' => '2026-12', 'consented_at' => now()])->save();
        if (! $parent->subscriptions()->exists()) {
            $parent->subscriptions()->create(['plan_id' => Plan::where('slug', 'family')->value('id'), 'status' => 'active', 'current_period_end' => now()->addMonth()]);
        }
        if (! $parent->children()->exists()) {
            $points = app(PointsService::class);
            $aina = $parent->children()->create(['name' => 'Aina', 'dob' => now()->subYears(9)->subMonths(3)->toDateString(), 'gender' => 'female', 'age' => 9, 'age_group' => 'smart', 'centre_id' => $demoCentre?->id, 'consented_at' => now(), 'avatar' => '🐱', 'access_code' => 'AIN-A01', 'xp' => 0]);
            $danial = $parent->children()->create(['name' => 'Danial', 'dob' => now()->subYears(12)->subMonths(5)->toDateString(), 'gender' => 'male', 'age' => 12, 'age_group' => 'young', 'centre_id' => $demoCentre?->id, 'consented_at' => now(), 'avatar' => '🦊', 'access_code' => 'DAN-12X', 'xp' => 0, 'owned_avatars' => ['🦊']]);
            $enrolment = app(\App\Services\EnrolmentService::class);
            $enrolment->autoAssign($aina);     // joins this month's Smart Spenders cohort
            $enrolment->autoAssign($danial);   // no Young Investors cohort yet: waits for the centre
            $points->credit($aina, 'pocket', 250, 'module', 'Welcome bonus (demo)');
            $points->credit($aina, 'vault', 1200, 'module', 'Saved points (demo)');
            $aina->update(['xp' => 1450]);
        }
    }
}
