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

        $this->call(PlanSeeder::class);

        // Sample gold price — the admin updates it from Admin → Gold price.
        GoldPrice::updateOrCreate(['price_date' => today()], ['rm_per_gram' => 500.00]);

        $this->call(CentreSeeder::class);

        User::updateOrCreate(['email' => 'admin@moneysmartkids.test'], ['name' => 'Program Admin', 'password' => 'password', 'role' => 'admin']);

        // Demo family so the app has something to show.
        $demoCentre = \App\Models\Centre::where('code', 'MSK-0001')->first();
        $parent = User::updateOrCreate(['email' => 'parent@moneysmartkids.test'], ['name' => 'Demo Parent', 'password' => 'password', 'role' => 'parent', 'phone' => '012-3456789', 'centre_id' => $demoCentre?->id]);
        $parent->forceFill(['email_verified_at' => now(), 'consent_version' => '2026-12', 'consented_at' => now()])->save();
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

            // Aina is on the Monthly plan, paid by a saved test card that renews automatically. Danial has no plan yet.
            $monthly = Plan::where('slug', 'monthly')->first();
            $payment = app(\App\Services\SubscriptionService::class)->createPayment($parent, collect([[$aina, $monthly]]), false, 'card');
            app(\App\Services\PaymentService::class)->complete($payment, 'SIM-DEMO', 'card', \App\Services\Payments\SimulatedGateway::cardFor('4242'));
        }

        // URS FR-019: a demo trainer and the Week 3 live class of month 2 for the demo cohort.
        $trainer = User::updateOrCreate(['email' => 'trainer@moneysmartkids.test'], ['name' => 'Coach Hafiz', 'password' => 'password', 'role' => User::TRAINER, 'is_active' => true]);
        $cohort = \App\Models\Cohort::where('age_group', 'smart')->orderBy('id')->first();
        $month2 = \App\Models\LearningModule::where('tier', 'smart')->where('sequence', 2)->first();
        if ($cohort && $month2 && ! \App\Models\LiveSession::exists()) {
            $start = \Illuminate\Support\Carbon::parse($cohort->journeyStart()->toDateString().' 16:00', 'Asia/Kuala_Lumpur')->addMonthNoOverflow()->addDays(14);
            $session = \App\Models\LiveSession::create([
                'title' => "Month 2: {$month2->title} (Interact & Learn)", 'learning_module_id' => $month2->id, 'age_group' => 'smart',
                'starts_at' => $start->utc(), 'duration_minutes' => 60, 'capacity' => 25, 'trainer_id' => $trainer->id,
                'meeting_url' => 'https://meet.google.com/abc-defg-hij', 'provider' => 'google_meet', 'notes' => 'Have a pencil and your Three Jars worksheet ready.',
            ]);
            $session->centres()->sync([$cohort->centre_id]);
            app(\App\Services\LiveSessionService::class)->syncRoster($session);
        }
    }
}
