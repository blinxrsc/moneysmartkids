<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Centre;
use App\Models\Cohort;
use App\Models\LicenceFee;
use App\Models\LicencePackage;
use App\Models\Payment;
use App\Models\User;
use App\Services\PaymentService;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** URS Module 1: Centre & Cohort Management (FR-001, FR-002). */
class CentreCohortTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private LicencePackage $package;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ModuleSeeder::class);
        $this->admin = User::create(['name' => 'HQ', 'email' => 'hq@x.test', 'password' => 'password', 'role' => User::ADMIN]);
        $this->package = LicencePackage::create(['name' => 'Standard', 'fee_cents' => 900000, 'duration_months' => 12]);
    }

    private function makeCentre(array $attrs = []): Centre
    {
        $owner = User::create(['name' => 'Owner', 'email' => uniqid().'@x.test', 'password' => 'password', 'role' => User::LICENSEE]);

        return Centre::create([...['code' => Centre::nextCode(), 'name' => 'Centre', 'owner_id' => $owner->id, 'licence_package_id' => $this->package->id, 'status' => 'active', 'royalty_hq_percent' => 60], ...$attrs]);
    }

    public function test_hq_creates_centre_with_new_owner_and_licence_fee(): void
    {
        $this->actingAs($this->admin)->post(route('admin.centres.store'), [
            'name' => 'Tadika Cerdik', 'royalty_hq_percent' => 60, 'licence_package_id' => $this->package->id,
            'owner_mode' => 'new', 'owner_name' => 'Puan Siti', 'owner_email' => 'Siti@Centre.test', 'issue_fee' => true,
            'bank_account_number' => '1234567890',
        ])->assertSessionHas('tempPassword');

        $centre = Centre::firstOrFail();
        $this->assertSame('MSK-0001', $centre->code);
        $this->assertSame('pending', $centre->status);
        $this->assertSame('siti@centre.test', $centre->owner->email);
        $this->assertSame(User::LICENSEE, $centre->owner->role);
        $this->assertTrue($centre->owner->must_change_password);
        $this->assertSame(900000, $centre->licenceFees()->first()->amount_cents);
        $this->assertSame('1234567890', $centre->bank_account_number);                       // readable via the model
        $this->assertStringNotContainsString('1234567890', (string) \DB::table('centres')->value('bank_account_number')); // encrypted at rest
        $this->assertTrue(AuditLog::where('action', 'centre.created')->exists());
    }

    public function test_paying_first_fee_activates_centre_and_sets_licence_period(): void
    {
        $centre = $this->makeCentre(['status' => 'pending']);
        $fee = app(\App\Services\LicenceFeeService::class)->issue($centre, $this->package);

        $this->actingAs($centre->owner)->post(route('centre.fees.pay', $fee))->assertRedirect();
        $payment = Payment::where('payable_id', $fee->id)->firstOrFail();
        $this->assertTrue(app(PaymentService::class)->complete($payment, 'SIM-1'));
        $this->assertFalse(app(PaymentService::class)->complete($payment, 'SIM-1'));    // duplicate callback ignored

        $centre->refresh();
        $this->assertSame('active', $centre->status);
        $this->assertTrue($centre->licence_start->isToday());
        $this->assertSame(today()->addMonths(12)->subDay()->toDateString(), $centre->licence_end->toDateString());
        $this->assertSame('paid', $fee->fresh()->status);
    }

    public function test_licensee_sees_only_their_own_centre_and_fees(): void
    {
        $mine = $this->makeCentre(['name' => 'Mine']);
        $other = $this->makeCentre(['name' => 'Other']);
        $otherFee = app(\App\Services\LicenceFeeService::class)->issue($other, $this->package);

        $this->actingAs($mine->owner)->get(route('centre.dashboard'))->assertInertia(fn ($p) => $p->where('centre.name', 'Mine'));
        $this->actingAs($mine->owner)->post(route('centre.fees.pay', $otherFee))->assertNotFound();
        $this->actingAs($mine->owner)->get(route('admin.centres.index'))->assertRedirect(route('centre.dashboard'));
    }

    public function test_expired_and_expiry_warning_are_worked_out_from_dates(): void
    {
        $expired = $this->makeCentre(['licence_start' => now()->subYear(), 'licence_end' => now()->subDay()]);
        $soon = $this->makeCentre(['licence_start' => now()->subMonths(11), 'licence_end' => now()->addDays(30)]);
        $this->assertSame('expired', $expired->effectiveStatus());
        $this->assertTrue($soon->expiryWarning());
        $this->assertSame('active', $soon->effectiveStatus());
    }

    public function test_licensee_manages_teachers_only_for_own_centre(): void
    {
        $mine = $this->makeCentre();
        $other = $this->makeCentre();

        $this->actingAs($mine->owner)->post(route('manage.teachers.store'), ['name' => 'Cikgu A', 'email' => 'a@t.test', 'centre_id' => $mine->id])->assertSessionHas('tempPassword');
        $this->actingAs($mine->owner)->post(route('manage.teachers.store'), ['name' => 'Cikgu B', 'email' => 'b@t.test', 'centre_id' => $other->id])->assertForbidden();

        $otherTeacher = User::create(['name' => 'X', 'email' => 'x@t.test', 'password' => 'password', 'role' => User::TEACHER, 'centre_id' => $other->id]);
        $this->actingAs($mine->owner)->post(route('manage.teachers.toggle', $otherTeacher))->assertNotFound();
        $this->assertSame(1, $mine->teachers()->count());
    }

    public function test_disabled_teacher_cannot_log_in(): void
    {
        $centre = $this->makeCentre();
        $teacher = User::create(['name' => 'T', 'email' => 't@t.test', 'password' => 'secret123', 'role' => User::TEACHER, 'centre_id' => $centre->id]);
        $this->actingAs($centre->owner)->post(route('manage.teachers.toggle', $teacher));
        $this->assertFalse($teacher->fresh()->is_active);

        auth()->logout();
        $this->post('/login', ['email' => 't@t.test', 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_temporary_password_must_be_changed_first(): void
    {
        $centre = $this->makeCentre();
        [$teacher, $temp] = app(\App\Services\StaffAccountService::class)->create(User::TEACHER, 'T', 'new@t.test', null, $centre->id);
        $this->post('/login', ['email' => 'new@t.test', 'password' => $temp]);
        $this->get(route('teacher.dashboard'))->assertRedirect(route('account.password'));
        $this->put(route('account.password.update'), ['current_password' => $temp, 'password' => 'newpass123', 'password_confirmation' => 'newpass123'])
            ->assertRedirect(route('teacher.dashboard'));
        $this->get(route('teacher.dashboard'))->assertOk();
    }

    public function test_cohort_teachers_must_belong_to_the_cohort_centre(): void
    {
        $centre = $this->makeCentre();
        $other = $this->makeCentre();
        $t1 = User::create(['name' => 'A', 'email' => 'a@t.test', 'password' => 'p', 'role' => User::TEACHER, 'centre_id' => $centre->id]);
        $t2 = User::create(['name' => 'B', 'email' => 'b@t.test', 'password' => 'p', 'role' => User::TEACHER, 'centre_id' => $other->id]);

        $this->actingAs($centre->owner)->post(route('manage.cohorts.store'), [
            'centre_id' => $centre->id, 'intake_month' => '2027-01', 'age_group' => 'smart', 'status' => 'planned',
            'teacher_ids' => [$t1->id, $t2->id], 'lead_teacher_id' => $t1->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $cohort = Cohort::firstOrFail();
        $this->assertSame([$t1->id], $cohort->teachers->pluck('id')->all());
        $this->assertSame('lead', $cohort->teachers->first()->pivot->role);
        $this->assertStringContainsString('Jan 2027', $cohort->name);

        // Same centre + month + age group twice is refused.
        $this->actingAs($centre->owner)->post(route('manage.cohorts.store'), ['centre_id' => $centre->id, 'intake_month' => '2027-01', 'age_group' => 'smart', 'status' => 'planned'])
            ->assertSessionHasErrors('intake_month');
    }

    public function test_teacher_assignment_to_modules_and_dashboard(): void
    {
        $centre = $this->makeCentre();
        $teacher = User::create(['name' => 'T', 'email' => 't@t.test', 'password' => 'p', 'role' => User::TEACHER, 'centre_id' => $centre->id]);
        $cohort = $centre->cohorts()->create(['name' => 'C', 'intake_month' => '2027-01-01', 'age_group' => 'smart']);
        $moduleIds = \App\Models\LearningModule::limit(2)->pluck('id')->all();

        $this->actingAs($this->admin)->put(route('manage.teachers.assign', $teacher), ['cohort_ids' => [$cohort->id], 'module_ids' => $moduleIds])->assertSessionHasNoErrors();
        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertInertia(fn ($p) => $p->has('cohorts', 1)->has('modules', 2));
    }

    public function test_manual_fee_payment_and_cancel(): void
    {
        $centre = $this->makeCentre();
        $fee = app(\App\Services\LicenceFeeService::class)->issue($centre, $this->package);
        $this->actingAs($this->admin)->post(route('admin.fees.paid', $fee), ['payment_reference' => 'MBB-123'])->assertSessionHasNoErrors();
        $this->assertSame('manual', $fee->fresh()->paid_via);
        $this->actingAs($this->admin)->post(route('admin.fees.cancel', $fee))->assertSessionHasErrors('fee');
    }
}
