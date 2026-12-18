<?php

namespace Database\Seeders;

use App\Models\Centre;
use App\Models\Cohort;
use App\Models\LearningModule;
use App\Models\LicencePackage;
use App\Models\User;
use Illuminate\Database\Seeder;

/** URS Module 1 seed data: licence packages (FR-005) and a demo centre. */
class CentreSeeder extends Seeder
{
    public function run(): void
    {
        // Durations and student caps are placeholders: confirm in Admin → Licence packages.
        $standard = LicencePackage::updateOrCreate(['name' => 'Standard'], [
            'fee_cents' => 900000, 'duration_months' => 12, 'max_students' => 100,
            'description' => 'Licence to run Money Smart Kids at one centre.',
            'features' => ['12-module curriculum and teacher kits', 'Platform access for HQ, teachers, parents and students', 'Teacher training'],
        ]);
        LicencePackage::updateOrCreate(['name' => 'Premium'], [
            'fee_cents' => 1500000, 'duration_months' => 12, 'max_students' => null,
            'description' => 'Licence with unlimited students and marketing support.',
            'features' => ['Everything in Standard', 'Unlimited students', 'Launch event and marketing kit'],
        ]);

        // Demo licensee, centre and teacher (change or delete before going live).
        $owner = User::updateOrCreate(['email' => 'licensee@moneysmartkids.test'], [
            'name' => 'Demo Licensee', 'password' => 'password', 'role' => User::LICENSEE, 'phone' => '012-3456789',
        ]);
        $centre = Centre::updateOrCreate(['code' => 'MSK-0001'], [
            'name' => 'Tadika Cerdik Bangsar', 'company_name' => 'Cerdik Edu Sdn Bhd', 'ssm_number' => '202401012345 (1550000-A)',
            'email' => 'bangsar@cerdik.test', 'phone' => '03-22001234', 'address' => '12, Jalan Telawi 3, Bangsar Baru', 'city' => 'Kuala Lumpur', 'state' => 'W.P. Kuala Lumpur',
            'owner_id' => $owner->id, 'licence_package_id' => $standard->id,
            'licence_start' => now()->subMonths(2)->startOfMonth(), 'licence_end' => now()->subMonths(2)->startOfMonth()->addMonths(12)->subDay(),
            'status' => 'active', 'royalty_hq_percent' => 60,
        ]);
        if (! $centre->licenceFees()->exists()) {
            $centre->licenceFees()->create([
                'licence_package_id' => $standard->id, 'reference' => 'LF-DEMO-0001', 'description' => 'Licence fee: Standard package (12 months)',
                'amount_cents' => $standard->fee_cents, 'due_date' => now()->subMonths(2)->toDateString(),
                'status' => 'paid', 'paid_at' => now()->subMonths(2), 'paid_via' => 'manual', 'payment_reference' => 'DEMO-TRANSFER',
            ]);
        }
        $teacher = User::updateOrCreate(['email' => 'teacher@moneysmartkids.test'], [
            'name' => 'Cikgu Aisyah', 'password' => 'password', 'role' => User::TEACHER, 'centre_id' => $centre->id, 'phone' => '011-2345678',
        ]);
        $month = now()->startOfMonth();
        $cohort = Cohort::updateOrCreate(['centre_id' => $centre->id, 'intake_month' => $month->toDateString(), 'age_group' => 'smart'], [
            'name' => Cohort::defaultName($centre, $month->toDateString(), 'smart'), 'status' => 'active', 'capacity' => 20,
        ]);
        $cohort->teachers()->syncWithoutDetaching([$teacher->id => ['role' => 'lead']]);
        $teacher->teachingModules()->syncWithoutDetaching(LearningModule::where('tier', 'smart')->pluck('id'));
    }
}
