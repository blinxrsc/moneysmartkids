<?php

namespace Tests\Feature;

use App\Models\Centre;
use App\Models\Child;
use App\Models\Cohort;
use App\Models\User;
use App\Models\VerificationCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** URS Module 2: Student Registration (FR-003, FR-004). */
class StudentRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private Centre $centre;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@x.test', 'password' => 'password', 'role' => User::LICENSEE]);
        $this->centre = Centre::create(['code' => 'MSK-0001', 'name' => 'Cerdik', 'status' => 'active', 'owner_id' => $this->owner->id, 'royalty_hq_percent' => 60]);
    }

    private function verifiedParent(): User
    {
        $p = User::create(['name' => 'Parent', 'email' => 'p@x.test', 'phone' => '0123456789', 'password' => 'password', 'role' => User::PARENT]);
        $p->forceFill(['email_verified_at' => now()])->save();

        return $p;
    }

    private function childData(array $over = []): array
    {
        return [...['name' => 'Aina', 'dob' => now()->subYears(9)->toDateString(), 'gender' => 'female', 'avatar' => '🐷', 'centre_id' => $this->centre->id, 'consent' => true], ...$over];
    }

    public function test_parent_registers_with_centre_and_consent_then_must_verify(): void
    {
        $this->post('/register', [
            'name' => 'Siti', 'email' => 'Siti@Mail.test', 'phone' => '012-345 6789', 'centre_id' => $this->centre->id,
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'consent' => true,
        ])->assertRedirect(route('verify.show'));

        $user = User::where('email', 'siti@mail.test')->firstOrFail();
        $this->assertSame($this->centre->id, $user->centre_id);
        $this->assertNotNull($user->consented_at);
        $this->assertSame('2026-12', $user->consent_version);
        $this->get(route('parent.dashboard'))->assertRedirect(route('verify.show'));
    }

    public function test_registration_needs_an_open_centre_and_malaysian_phone(): void
    {
        $closed = Centre::create(['code' => 'MSK-0002', 'name' => 'Closed', 'status' => 'suspended', 'royalty_hq_percent' => 60]);
        $this->post('/register', [
            'name' => 'A', 'email' => 'a@mail.test', 'phone' => '123', 'centre_id' => $closed->id,
            'password' => 'secret123', 'password_confirmation' => 'secret123', 'consent' => true,
        ])->assertSessionHasErrors(['phone', 'centre_id']);
        $this->assertGuest();
    }

    public function test_email_code_verifies_and_wrong_codes_are_limited(): void
    {
        $p = User::create(['name' => 'P', 'email' => 'p@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $this->actingAs($p)->post(route('verify.send'), ['channel' => 'email'])->assertSessionHasNoErrors();
        Mail::assertSent(\App\Mail\VerificationCodeMail::class, function ($mail) use (&$code) {
            $code = $mail->code;

            return $mail->hasTo('p@x.test');
        });

        $wrong = $code === '111111' ? '222222' : '111111';
        $this->post(route('verify.confirm'), ['channel' => 'email', 'code' => $wrong])->assertSessionHasErrors('code');
        $this->assertSame(1, VerificationCode::first()->attempts);

        $this->post(route('verify.confirm'), ['channel' => 'email', 'code' => $code])->assertRedirect(route('parent.dashboard'));
        $this->assertNotNull($p->fresh()->email_verified_at);
        $this->get(route('parent.dashboard'))->assertOk();
    }

    public function test_expired_code_is_refused_and_resend_is_throttled(): void
    {
        $p = User::create(['name' => 'P', 'email' => 'p@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $this->actingAs($p)->post(route('verify.send'), ['channel' => 'email']);
        $this->post(route('verify.send'), ['channel' => 'email'])->assertSessionHasErrors('code');   // within 60 seconds
        $this->travel(11)->minutes();
        $this->post(route('verify.confirm'), ['channel' => 'email', 'code' => '123456'])->assertSessionHasErrors('code');
        $this->assertNull($p->fresh()->email_verified_at);
    }

    public function test_phone_code_goes_to_normalised_number(): void
    {
        $p = User::create(['name' => 'P', 'email' => 'p@x.test', 'phone' => '012-345 6789', 'password' => 'password', 'role' => User::PARENT]);
        $this->actingAs($p)->post(route('verify.send'), ['channel' => 'phone'])->assertSessionHasNoErrors();
        $this->assertSame('60123456789', VerificationCode::first()->destination);
    }

    public function test_child_profile_sets_age_group_and_joins_open_cohort(): void
    {
        $cohort = $this->centre->cohorts()->create(['name' => 'Smart', 'intake_month' => now()->startOfMonth(), 'age_group' => 'smart', 'status' => 'active', 'capacity' => 1]);
        $p = $this->verifiedParent();
        $this->actingAs($p)->post(route('parent.children.store'), $this->childData())->assertSessionHasNoErrors();

        $aina = Child::firstOrFail();
        $this->assertSame('smart', $aina->age_group);
        $this->assertSame(9, $aina->age);
        $this->assertSame($cohort->id, $aina->cohort_id);
        $this->assertNotNull($aina->consented_at);

        // Cohort is now full: the next child waits for the centre to place them.
        $this->post(route('parent.children.store'), $this->childData(['name' => 'Adam']))->assertSessionHasNoErrors();
        $this->assertNull(Child::where('name', 'Adam')->first()->cohort_id);
    }

    public function test_child_must_be_5_to_13_and_have_consent(): void
    {
        $p = $this->verifiedParent();
        $this->actingAs($p)->post(route('parent.children.store'), $this->childData(['dob' => now()->subYears(4)->toDateString()]))->assertSessionHasErrors('dob');
        $this->post(route('parent.children.store'), $this->childData(['dob' => now()->subYears(15)->toDateString()]))->assertSessionHasErrors('dob');
        $this->post(route('parent.children.store'), $this->childData(['consent' => false]))->assertSessionHasErrors('consent');
        $this->assertSame(0, Child::count());
    }

    public function test_age_follows_date_of_birth(): void
    {
        $p = $this->verifiedParent();
        $child = $p->children()->create(['name' => 'K', 'dob' => now()->subYears(7)->addDays(3)->toDateString(), 'age' => 6, 'access_code' => 'AAA-111']);
        $this->assertSame(6, $child->age);
        $this->travel(4)->days();
        $this->assertSame(7, $child->fresh()->age);
    }

    public function test_licensee_sees_and_places_only_own_students(): void
    {
        $other = Centre::create(['code' => 'MSK-0002', 'name' => 'Other', 'status' => 'active', 'royalty_hq_percent' => 60]);
        $mineCohort = $this->centre->cohorts()->create(['name' => 'Mine', 'intake_month' => now()->addMonth()->startOfMonth(), 'age_group' => 'smart']);
        $otherCohort = $other->cohorts()->create(['name' => 'Theirs', 'intake_month' => now()->startOfMonth(), 'age_group' => 'smart']);
        $p = $this->verifiedParent();
        $mine = $p->children()->create(['name' => 'Mine', 'age' => 9, 'centre_id' => $this->centre->id, 'access_code' => 'AAA-111']);
        $theirs = $p->children()->create(['name' => 'Theirs', 'age' => 9, 'centre_id' => $other->id, 'access_code' => 'BBB-222']);

        $this->actingAs($this->owner)->get(route('manage.students.index'))
            ->assertInertia(fn ($page) => $page->component('Manage/Students')->has('students', 1)->where('students.0.name', 'Mine'));
        $this->put(route('manage.students.assign', $mine), ['cohort_id' => $mineCohort->id])->assertSessionHasNoErrors();
        $this->assertSame($mineCohort->id, $mine->fresh()->cohort_id);
        $this->put(route('manage.students.assign', $mine), ['cohort_id' => $otherCohort->id])->assertSessionHasErrors('cohort_id');
        $this->put(route('manage.students.assign', $theirs), ['cohort_id' => $otherCohort->id])->assertNotFound();
    }

    public function test_moving_centre_clears_cohort(): void
    {
        $other = Centre::create(['code' => 'MSK-0002', 'name' => 'Other', 'status' => 'active', 'royalty_hq_percent' => 60]);
        $cohort = $this->centre->cohorts()->create(['name' => 'C', 'intake_month' => now()->startOfMonth(), 'age_group' => 'smart', 'status' => 'active']);
        $p = $this->verifiedParent();
        $this->actingAs($p)->post(route('parent.children.store'), $this->childData());
        $child = Child::firstOrFail();
        $this->assertSame($cohort->id, $child->cohort_id);

        $this->put(route('parent.children.update', $child), $this->childData(['centre_id' => $other->id]))->assertSessionHasNoErrors();
        $this->assertSame($other->id, $child->fresh()->centre_id);
        $this->assertNull($child->fresh()->cohort_id);
    }
}
