<?php

namespace Tests\Feature;

use App\Livewire\Auth\RegisterGym;
use App\Livewire\Partner\Dashboard;
use App\Livewire\Platform\Gyms\Show as GymShow;
use App\Livewire\Platform\Partners\Index;
use App\Livewire\Platform\Partners\Show as PartnerShow;
use App\Models\City;
use App\Models\Gym;
use App\Models\Partner;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerProgramTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-12 10:00'));
        $this->admin = User::factory()->create();
        $this->admin->assignRole('super_admin');
    }

    protected function createPartner(array $attributes = []): Partner
    {
        return Partner::factory()->create($attributes + ['name' => 'FitGrow Solutions']);
    }

    protected function registerThroughLink(?string $code, string $gymName): Gym
    {
        $city = City::factory()->create();

        Livewire::withQueryParams(array_filter(['ref' => $code]))->test(RegisterGym::class)
            ->set('city_id', (string) $city->id)->set('gym_name', $gymName)
            ->set('owner_name', 'Asha')->set('email', strtolower(str_replace(' ', '', $gymName)).'@example.test')->set('phone', '9876543210')
            ->set('password', 'secret-pass')->set('password_confirmation', 'secret-pass')->set('terms', true)
            ->call('register')
            ->assertHasNoErrors();

        return Gym::where('name', $gymName)->sole();
    }

    public function test_super_admin_creates_a_partner_who_signs_in_to_the_partner_panel(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(Index::class)
            ->call('create')
            ->set('name', 'FitGrow Solutions')->set('contactName', 'Ravi Kumar')->set('email', 'ravi@fitgrow.test')
            ->set('phone', '9811100000')->set('password', 'partner-pass')
            ->set('maxTrialMonths', '2')->set('minMonthlyFee', '499')
            ->call('save')
            ->assertHasNoErrors();

        $partner = Partner::sole();
        $this->assertSame('FitGrow Solutions', $partner->name);
        $this->assertEquals(30.0, (float) $partner->commission_percent);
        $this->assertSame(2, $partner->max_trial_months);
        $this->assertMatchesRegularExpression('/^[A-Z0-9]{8}$/', $partner->code);
        $this->assertTrue($partner->user->isPartner());
        $this->assertSame(route('partner.dashboard'), $partner->user->homeRoute());

        $this->actingAs($partner->user)->get(route('partner.dashboard'))->assertOk()->assertSee($partner->referralUrl());
        $this->actingAs($partner->user)->get(route('platform.dashboard'))->assertForbidden();
        $this->actingAs($this->gymOf($this->createGymOwner())->owner)->get(route('partner.dashboard'))->assertForbidden();
    }

    public function test_gyms_registered_with_the_partner_link_are_credited_to_the_partner(): void
    {
        $partner = $this->createPartner();

        $this->get(route('register.gym', ['ref' => $partner->code]))->assertOk()->assertSee('Referred by FitGrow Solutions');
        $credited = $this->registerThroughLink($partner->code, 'Pulse Fitness');
        $this->assertSame($partner->id, $credited->partner_id);

        auth()->logout();
        session()->flush();
        $this->assertNull($this->registerThroughLink(null, 'Solo Gym')->partner_id);

        $partner->forceFill(['status' => 'inactive'])->save();
        auth()->logout();
        $this->assertNull($this->registerThroughLink($partner->code, 'Late Gym')->partner_id);
    }

    public function test_partner_sets_trial_and_fee_of_their_gyms_within_their_limits(): void
    {
        $partner = $this->createPartner(['max_trial_months' => 2, 'min_monthly_fee' => 499]);
        $gym = $this->gymOf($this->createGymOwner('Pulse Fitness'));
        $gym->forceFill(['partner_id' => $partner->id])->save();
        $otherGym = $this->gymOf($this->createGymOwner('Not Theirs'));

        $this->actingAs($partner->user);

        Livewire::test(Dashboard::class)
            ->call('editPlan', $gym->id)
            ->set('trialMonths', '3')->set('monthlyFee', '299')
            ->call('savePlan')
            ->assertHasErrors(['trialMonths', 'monthlyFee']);

        Livewire::test(Dashboard::class)
            ->call('editPlan', $gym->id)
            ->set('trialMonths', '2')->set('monthlyFee', '799')
            ->call('savePlan')
            ->assertHasNoErrors();

        $gym->refresh();
        $this->assertSame(2, $gym->trial_months);
        $this->assertEquals(799.0, $gym->monthlyFee());
        $this->assertSame('2027-02-11', $gym->trialEndsOn()->toDateString());

        Livewire::test(Dashboard::class)->call('editPlan', $otherGym->id)->assertNotFound();
    }

    public function test_partner_earns_their_commission_on_payments_from_their_gyms(): void
    {
        $partner = $this->createPartner();
        $billing = app(BillingService::class);
        $theirs = $this->gymOf($this->createGymOwner('Pulse Fitness'));
        $theirs->forceFill(['partner_id' => $partner->id])->save();
        $billing->setPlan($theirs, 1000, 0);
        $notTheirs = $this->gymOf($this->createGymOwner('Other Gym'));
        $billing->setPlan($notTheirs, 1000, 0);

        $this->travelTo(Carbon::parse('2027-01-05'));
        $billing->recordPayment($billing->generateInvoice($theirs, Carbon::parse('2026-12-01')), 600, 'upi');
        $billing->recordPayment($billing->generateInvoice($notTheirs, Carbon::parse('2026-12-01')), 500, 'upi');

        $this->actingAs($partner->user)->get(route('partner.dashboard'))
            ->assertOk()->assertSee('Pulse Fitness')->assertDontSee('Other Gym')->assertSee('₹180');

        $this->actingAs($this->admin)->get(route('platform.partners.index'))->assertOk()->assertSee('FitGrow Solutions')->assertSee('₹180');
    }

    public function test_super_admin_credits_existing_gyms_to_a_partner(): void
    {
        $partner = $this->createPartner();
        $gym = $this->gymOf($this->createGymOwner('Old Gym'));
        $another = $this->gymOf($this->createGymOwner('Another Gym'));
        $this->actingAs($this->admin);

        Livewire::test(GymShow::class, ['gym' => $gym])->set('partnerId', (string) $partner->id)->call('savePartner')->assertHasNoErrors();
        $this->assertSame($partner->id, $gym->fresh()->partner_id);

        Livewire::test(PartnerShow::class, ['partner' => $partner])
            ->set('gymSearch', 'Anoth')->assertSee('Another Gym')
            ->call('assignGym', $another->id)
            ->call('removeGym', $gym->id);

        $this->assertSame($partner->id, $another->fresh()->partner_id);
        $this->assertNull($gym->fresh()->partner_id);
    }

    public function test_a_deactivated_partner_cannot_open_the_panel(): void
    {
        $partner = $this->createPartner();
        $this->actingAs($this->admin);

        Livewire::test(Index::class)->call('toggleActive', $partner->id);

        $this->assertFalse($partner->fresh()->isActive());
        $this->actingAs($partner->user->fresh())->get(route('partner.dashboard'))->assertRedirect();
    }
}
