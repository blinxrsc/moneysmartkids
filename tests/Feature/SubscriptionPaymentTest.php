<?php

namespace Tests\Feature;

use App\Mail\NoticeMail;
use App\Models\Centre;
use App\Models\Child;
use App\Models\Payment;
use App\Models\Plan;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\PaymentService;
use App\Services\Payments\SimulatedGateway;
use App\Services\RenewalService;
use App\Services\SubscriptionService;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/** URS Module 3: Subscription & Payment (FR-005, FR-006, FR-008). */
class SubscriptionPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private Child $aina;

    private Child $danial;

    private Plan $monthly;

    private Plan $annual;

    private Centre $centre;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.payment_gateway' => 'simulated']);
        $this->seed(PlanSeeder::class);
        $this->monthly = Plan::where('slug', 'monthly')->first();
        $this->annual = Plan::where('slug', 'annual')->first();
        $owner = User::create(['name' => 'Owner', 'email' => 'owner@x.test', 'password' => 'password', 'role' => User::LICENSEE]);
        $this->centre = Centre::create(['code' => 'MSK-0001', 'name' => 'Cerdik', 'status' => 'active', 'owner_id' => $owner->id, 'royalty_hq_percent' => 60]);
        $this->parent = User::create(['name' => 'Parent', 'email' => 'p@x.test', 'phone' => '0123456789', 'password' => 'password', 'role' => User::PARENT]);
        $this->parent->forceFill(['email_verified_at' => now()])->save();
        $this->aina = $this->parent->children()->create(['name' => 'Aina', 'age' => 9, 'access_code' => 'AIN-001', 'centre_id' => $this->centre->id]);
        $this->danial = $this->parent->children()->create(['name' => 'Danial', 'age' => 12, 'access_code' => 'DAN-001', 'centre_id' => $this->centre->id]);
    }

    private function checkout(array $items): Payment
    {
        $this->actingAs($this->parent)->post(route('parent.checkout'), ['items' => $items])->assertRedirect();

        return Payment::latest('id')->first();
    }

    private function payWithCard(Payment $payment, string $card = '4242'): void
    {
        $this->actingAs($this->parent)->post(route('payments.simulated.confirm', $payment), ['method' => 'card', 'card' => $card, 'save_card' => true])
            ->assertRedirect(route('parent.billing'));
    }

    public function test_plans_are_priced_per_child(): void
    {
        $this->assertSame(12000, $this->monthly->price_cents);
        $this->assertSame(120000, $this->annual->price_cents);
        $this->assertSame('year', $this->annual->interval);
    }

    public function test_one_payment_can_cover_several_children_with_a_reference(): void
    {
        $payment = $this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id], ['child_id' => $this->danial->id, 'plan_id' => $this->annual->id]]);

        $this->assertSame(132000, $payment->amount_cents);
        $this->assertCount(2, $payment->items);
        $this->assertMatchesRegularExpression('/^MSK-\d{4}-\d{6}$/', $payment->reference);
        $this->assertSame($this->centre->id, $payment->items->first()->centre_id);
        $this->assertFalse($this->aina->fresh()->hasAccess());
    }

    public function test_paying_opens_learning_for_each_child_and_saves_the_card(): void
    {
        $payment = $this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id], ['child_id' => $this->danial->id, 'plan_id' => $this->annual->id]]);
        $this->payWithCard($payment);

        $aina = $this->aina->fresh()->subscription;
        $danial = $this->danial->fresh()->subscription;
        $this->assertSame('active', $aina->effectiveStatus());
        $this->assertTrue($aina->current_period_end->between(now()->addMonth()->subMinute(), now()->addMonth()->addMinute()));
        $this->assertTrue($danial->current_period_end->between(now()->addYear()->subMinute(), now()->addYear()->addMinute()));
        $this->assertTrue($aina->auto_renew);
        $this->assertSame('4242', $aina->paymentMethod->last4);
        $this->assertStringNotContainsString('sim_tok', json_encode($aina->paymentMethod->toArray()));

        $this->post(route('kid.login'), ['code' => 'AIN-001'])->assertRedirect(route('kid.home'));
    }

    public function test_duplicate_confirmation_is_ignored(): void
    {
        $payment = $this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]);
        $service = app(PaymentService::class);
        $this->assertTrue($service->complete($payment, 'REF-1'));
        $end = $this->aina->fresh()->subscription->current_period_end;
        $this->assertFalse($service->complete($payment, 'REF-1'));
        $this->assertEquals($end, $this->aina->fresh()->subscription->current_period_end);
    }

    public function test_paying_early_adds_on_to_the_current_period(): void
    {
        $service = app(PaymentService::class);
        $service->complete($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]), 'A');
        $firstEnd = $this->aina->fresh()->subscription->current_period_end;
        $service->complete($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->annual->id]]), 'B');

        $sub = $this->aina->fresh()->subscription;
        $this->assertEquals($firstEnd->copy()->addYear()->toDateString(), $sub->current_period_end->toDateString());
        $this->assertSame($this->annual->id, $sub->plan_id);
    }

    public function test_parent_cannot_pay_for_someone_elses_child(): void
    {
        $other = User::create(['name' => 'Other', 'email' => 'o@x.test', 'password' => 'password', 'role' => User::PARENT]);
        $other->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($other)->post(route('parent.checkout'), ['items' => [['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]])
            ->assertSessionHasErrors('children');
        $this->assertSame(0, Payment::count());
    }

    public function test_grace_period_keeps_access_then_stops(): void
    {
        app(PaymentService::class)->complete($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]), 'A');
        $sub = $this->aina->fresh()->subscription;

        $sub->update(['current_period_end' => now()->subDays(3)]);
        $this->assertSame('grace', $sub->fresh()->effectiveStatus());
        $this->post(route('kid.login'), ['code' => 'AIN-001'])->assertRedirect(route('kid.home'));

        $sub->update(['current_period_end' => now()->subDays(8)]);
        $this->assertSame('expired', $sub->fresh()->effectiveStatus());
        $this->post(route('kid.login'), ['code' => 'AIN-001'])->assertSessionHasErrors('code');

        Setting::put('grace_days', 10);
        $this->assertSame('grace', $sub->fresh()->effectiveStatus());
    }

    public function test_saved_card_renews_automatically(): void
    {
        $this->payWithCard($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]));
        $sub = $this->aina->fresh()->subscription;
        $sub->update(['current_period_end' => now()->addHours(12)]);

        $result = app(RenewalService::class)->run();

        $this->assertSame(1, $result['renewed']);
        $sub->refresh();
        $this->assertEquals(now()->addHours(12)->addMonth()->toDateString(), $sub->current_period_end->toDateString());
        $renewal = Payment::where('is_renewal', true)->first();
        $this->assertSame('paid', $renewal->status);
        $this->assertSame('card', $renewal->method);
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->title === 'Plan renewed' && $m->hasTo('p@x.test'));

        // Running again the same day does nothing more.
        $this->assertSame(0, app(RenewalService::class)->run()['renewed']);
    }

    public function test_declined_renewal_goes_to_grace_and_stops_after_three_tries(): void
    {
        $this->payWithCard($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]), '0002');
        $sub = $this->aina->fresh()->subscription;
        $sub->update(['current_period_end' => now()->subHour()]);

        for ($day = 1; $day <= 4; $day++) {
            app(RenewalService::class)->run();
            $sub->refresh()->update(['last_renewal_attempt_at' => now()->subDay()]);   // next day
        }

        $sub->refresh();
        $this->assertSame('past_due', $sub->status);
        $this->assertSame(3, $sub->renewal_attempts);
        $this->assertSame(3, Payment::where('is_renewal', true)->where('status', 'failed')->count());
        $this->assertSame('grace', $sub->effectiveStatus());
        $this->assertTrue($this->aina->fresh()->hasAccess());
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->title === 'Payment did not go through');

        // Paying by hand during the grace period brings it back, continuing from the old end date.
        $oldEnd = $sub->current_period_end;
        app(PaymentService::class)->complete($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]), 'FPX-1', 'fpx');
        $sub->refresh();
        $this->assertSame('active', $sub->effectiveStatus());
        $this->assertSame(0, $sub->renewal_attempts);
        $this->assertEquals($oldEnd->copy()->addMonth()->toDateString(), $sub->current_period_end->toDateString());
    }

    public function test_parents_paying_by_hand_get_one_reminder(): void
    {
        app(PaymentService::class)->complete($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]), 'FPX-1', 'fpx');
        $this->aina->fresh()->subscription->update(['current_period_end' => now()->addDays(5)]);

        $this->assertSame(1, app(RenewalService::class)->run()['reminded']);
        $this->assertSame(0, app(RenewalService::class)->run()['reminded']);
        Mail::assertSent(NoticeMail::class, fn ($m) => $m->title === 'Plan ending soon');
    }

    public function test_turning_off_auto_renew_keeps_paid_time_and_stops_charges(): void
    {
        $this->payWithCard($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]));
        $sub = $this->aina->fresh()->subscription;
        $this->actingAs($this->parent)->post(route('parent.subscriptions.cancel', $sub))->assertSessionHas('success');

        $sub->refresh();
        $this->assertFalse($sub->auto_renew);
        $this->assertSame('cancelled', $sub->effectiveStatus());
        $this->assertTrue($this->aina->fresh()->hasAccess());

        $sub->update(['current_period_end' => now()->addHours(2)]);
        $this->assertSame(0, app(RenewalService::class)->run()['renewed']);

        // A cancelled plan gets no grace period once it ends.
        $sub->update(['current_period_end' => now()->subDay()]);
        $this->assertFalse($this->aina->fresh()->hasAccess());

        $this->actingAs($this->parent)->post(route('parent.subscriptions.resume', $sub))->assertStatus(422);
    }

    public function test_older_family_plan_still_covers_children(): void
    {
        $this->parent->subscriptions()->create(['plan_id' => $this->monthly->id, 'status' => 'active', 'current_period_end' => now()->addWeek()]);
        $this->assertTrue($this->danial->fresh()->hasAccess());
    }

    public function test_hq_payment_report_export_and_manual_recording(): void
    {
        $admin = User::create(['name' => 'HQ', 'email' => 'hq@x.test', 'password' => 'password', 'role' => User::ADMIN]);
        app(PaymentService::class)->complete($this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]), 'FPX-1', 'fpx');
        $pending = $this->checkout([['child_id' => $this->danial->id, 'plan_id' => $this->annual->id]]);

        $this->actingAs($admin)->get(route('admin.payments'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Admin/Payments')
                ->where('totals.paid_cents', 12000)->where('totals.pending_count', 1)
                ->where('byCentre.0.students', 1));

        $csv = $this->actingAs($admin)->get(route('admin.payments.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString($pending->reference, $csv);
        $this->assertStringContainsString('120.00', $csv);

        $this->actingAs($admin)->post(route('admin.payments.mark-paid', $pending), ['reference' => 'BANK-778', 'note' => 'Paid at centre'])->assertSessionHas('success');
        $this->assertSame('paid', $pending->fresh()->status);
        $this->assertSame('manual', $pending->fresh()->method);
        $this->assertTrue($this->danial->fresh()->hasAccess());

        $this->actingAs($this->parent)->get(route('admin.payments'))->assertRedirect();   // the role check sends other users to their own home
    }

    public function test_test_payment_page_is_signed_and_owned(): void
    {
        $payment = $this->checkout([['child_id' => $this->aina->id, 'plan_id' => $this->monthly->id]]);
        $this->actingAs($this->parent)->get(route('payments.simulated', $payment))->assertForbidden();
        $this->actingAs($this->parent)->get(URL::temporarySignedRoute('payments.simulated', now()->addMinutes(5), ['payment' => $payment->id]))->assertOk();
    }
}
