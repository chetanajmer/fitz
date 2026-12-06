<?php

namespace Tests\Feature;

use App\Models\Enquiry;
use App\Models\PricingRate;
use App\Models\SaasInvoice;
use App\Services\BillingService;
use App\Services\MembershipService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_counts_only_active_members_with_valid_memberships(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15'));

        $owner = $this->createGymOwner();
        $gym = $this->gymOf($owner);
        $plan = $this->createPlan($gym);
        $memberships = app(MembershipService::class);

        $this->inGym($gym, function () use ($gym, $plan, $memberships) {
            // Billable: valid during February.
            $memberships->assign($this->createMember($gym), $plan, '2026-02-01');
            $memberships->assign($this->createMember($gym), $plan, '2026-01-20'); // ends 19 Feb — overlaps
            // Not billable: expired before February.
            $memberships->assign($this->createMember($gym), $plan, '2025-11-01');
            // Not billable: inactive member.
            $memberships->assign($this->createMember($gym, ['status' => 'inactive']), $plan, '2026-02-01');
            // Not billable: member without any membership, and an enquiry.
            $this->createMember($gym);
            Enquiry::create(['name' => 'Lead', 'phone' => '9000011111']);
        });

        $invoice = app(BillingService::class)->generateInvoice($gym, Carbon::parse('2026-02-01'));

        $this->assertSame(2, $invoice->active_members);
        $this->assertEquals(20.0, (float) $invoice->rate_per_member);
        $this->assertEquals(40.0, (float) $invoice->total);
        $this->assertSame('unpaid', $invoice->status->value);
    }

    public function test_price_changes_do_not_alter_existing_invoices(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15'));
        $gym = $this->gymOf($this->createGymOwner());
        $plan = $this->createPlan($gym);
        $this->inGym($gym, fn () => app(MembershipService::class)->assign($this->createMember($gym), $plan, '2026-01-25'));

        $billing = app(BillingService::class);
        $feb = $billing->generateInvoice($gym, Carbon::parse('2026-02-01'));

        PricingRate::create(['price_per_member' => 30, 'effective_from' => '2026-03-01']);

        $this->assertEquals(20.0, (float) $feb->fresh()->rate_per_member);
        $this->assertEquals(20.0, (float) $feb->fresh()->total);
        // Regenerating February returns the same snapshot instead of a new invoice.
        $this->assertSame($feb->id, $billing->generateInvoice($gym, Carbon::parse('2026-02-01'))->id);
        $this->assertEquals(30.0, PricingRate::rateOn('2026-03-01'));
    }

    public function test_payments_update_outstanding_balance(): void
    {
        $this->travelTo(Carbon::parse('2026-03-15'));
        $gym = $this->gymOf($this->createGymOwner());
        $plan = $this->createPlan($gym);
        $this->inGym($gym, function () use ($gym, $plan) {
            foreach (range(1, 5) as $i) {
                app(MembershipService::class)->assign($this->createMember($gym), $plan, '2026-02-01');
            }
        });

        $billing = app(BillingService::class);
        $invoice = $billing->generateInvoice($gym, Carbon::parse('2026-02-01'));
        $this->assertEquals(100.0, $billing->outstandingFor($gym));

        $billing->recordPayment($invoice, 60, 'upi');
        $this->assertSame('partial', $invoice->fresh()->status->value);
        $this->assertEquals(40.0, $billing->outstandingFor($gym));

        $billing->recordPayment($invoice, 40, 'bank_transfer');
        $this->assertSame('paid', $invoice->fresh()->status->value);
        $this->assertEquals(0.0, $billing->outstandingFor($gym));
    }

    public function test_flat_fee_gym_is_not_invoiced_during_the_trial_and_pays_by_day_in_the_month_it_ends(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00'));
        $gym = $this->gymOf($this->createGymOwner());
        $billing = app(BillingService::class);
        $billing->setPlan($gym, 999, 1);

        $this->assertSame('2026-12-14', $gym->trialEndsOn()->toDateString());
        $this->assertSame('2026-12-15', $gym->paidPlanStartsOn()->toDateString());
        $this->assertTrue($gym->isOnTrial());
        $this->assertTrue($billing->currentMonthEstimate($gym)['on_trial']);
        $this->assertEquals(0.0, $billing->currentMonthEstimate($gym)['amount']);

        $this->travelTo(Carbon::parse('2027-02-05'));

        $this->assertNull($billing->generateInvoice($gym, Carbon::parse('2026-11-01')));

        $december = $billing->generateInvoice($gym, Carbon::parse('2026-12-01'));
        $this->assertTrue($december->isFlatFee());
        $this->assertTrue($december->isProrated());
        $this->assertSame(17, $december->meta['billed_days']);
        $this->assertEquals(547.84, (float) $december->total); // 999 × 17/31

        $january = $billing->generateInvoice($gym, Carbon::parse('2027-01-01'));
        $this->assertFalse($january->isProrated());
        $this->assertEquals(999.0, (float) $january->total);
        $this->assertEquals(0.0, (float) $january->rate_per_member);
        $this->assertSame(2, SaasInvoice::count());
    }

    public function test_per_member_gym_with_a_trial_pays_only_for_the_days_after_it(): void
    {
        $this->travelTo(Carbon::parse('2026-11-15 10:00'));
        $gym = $this->gymOf($this->createGymOwner());
        $plan = $this->createPlan($gym, ['duration_type' => 'yearly', 'duration_days' => 365]);
        $this->inGym($gym, function () use ($gym, $plan) {
            app(MembershipService::class)->assign($this->createMember($gym), $plan, '2026-11-15');
            app(MembershipService::class)->assign($this->createMember($gym), $plan, '2026-11-15');
        });
        $billing = app(BillingService::class);
        $billing->setPlan($gym, null, 2);

        $this->travelTo(Carbon::parse('2027-03-05'));

        $this->assertNull($billing->generateInvoice($gym, Carbon::parse('2026-12-01')));

        $january = $billing->generateInvoice($gym, Carbon::parse('2027-01-01'));
        $this->assertSame(2, $january->active_members);
        $this->assertEquals(21.94, (float) $january->total); // 2 × ₹20 × 17/31
        $this->assertSame('2027-01-15', $january->meta['billed_from']);

        $this->assertEquals(40.0, (float) $billing->generateInvoice($gym, Carbon::parse('2027-02-01'))->total);
        $this->assertSame(['created' => 0, 'skipped' => 1], $billing->generateForAllGyms(Carbon::parse('2026-12-01')));
    }

    public function test_every_gym_follows_the_platform_default_plan_unless_it_has_its_own(): void
    {
        $this->travelTo(Carbon::parse('2026-10-10 10:00'));
        $existing = $this->gymOf($this->createGymOwner('Existing Gym'));
        $special = $this->gymOf($this->createGymOwner('Special Gym'));
        $billing = app(BillingService::class);

        $this->travelTo(Carbon::parse('2026-12-06'));
        $billing->setDefaultPlan(499, 1);
        $billing->setPlan($special, 799, 2);
        $existing->refresh();
        $special->refresh();

        // The existing gym follows the defaults: ₹499 / month after a 1-month trial from its registration.
        $this->assertSame(1, $existing->trialMonths());
        $this->assertEquals(499.0, $existing->monthlyFee());
        $this->assertFalse($existing->hasCustomPlan());
        $this->assertSame('2026-11-09', $existing->trialEndsOn()->toDateString());

        // The special gym keeps its own plan.
        $this->assertSame(2, $special->trialMonths());
        $this->assertEquals(799.0, $special->monthlyFee());
        $this->assertSame('2026-12-09', $special->trialEndsOn()->toDateString());

        $november = $billing->generateInvoice($existing, Carbon::parse('2026-11-01'));
        $this->assertEquals(349.3, (float) $november->total); // 499 × 21/30 (10–30 Nov)
        $this->assertNull($billing->generateInvoice($special, Carbon::parse('2026-11-01')));

        // Changing the default moves every gym that follows it, but not the special gym.
        $billing->setDefaultPlan(null, 3);
        $this->assertFalse($existing->fresh()->hasFlatFee());
        $this->assertSame(3, $existing->fresh()->trialMonths());
        $this->assertSame(2, $special->fresh()->trialMonths());

        // Clearing the gym's own values returns it to the defaults.
        $billing->setPlan($special, null, null);
        $this->assertFalse($special->fresh()->hasCustomPlan());
        $this->assertSame(3, $special->fresh()->trialMonths());
    }

    public function test_generate_invoices_command_runs_for_all_gyms(): void
    {
        $this->createGymOwner('A');
        $this->createGymOwner('B');
        $this->travelTo(now()->addMonthNoOverflow());

        $this->artisan('gymai:generate-invoices')->assertSuccessful();
        $this->assertSame(2, SaasInvoice::count());

        $this->artisan('gymai:generate-invoices')->assertSuccessful();
        $this->assertSame(2, SaasInvoice::count());
    }
}
