<?php

namespace App\Livewire\Platform;

use App\Models\Gym;
use App\Models\GymPricingOverride;
use App\Models\PlatformSetting;
use App\Models\PricingRate;
use App\Services\BillingService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.platform')]
#[Title('Pricing')]
class Pricing extends Component
{
    public string $price = '';

    public string $effectiveFrom = '';

    public string $notes = '';

    /** Default flat monthly fee for every gym; empty = billed per active member. */
    public string $defaultFee = '';

    public string $defaultTrialMonths = '1';

    public function mount(): void
    {
        $this->defaultFee = (string) (PlatformSetting::get('default_monthly_fee') ?? '');
        $this->defaultTrialMonths = (string) PlatformSetting::get('default_trial_months', 0);
        $this->price = (string) PricingRate::rateOn();
        $this->effectiveFrom = Carbon::today()->addMonthNoOverflow()->startOfMonth()->toDateString();
    }

    public function save(BillingService $billing): void
    {
        $this->validate([
            'price' => 'required|numeric|min:0|max:10000',
            'effectiveFrom' => 'required|date|after_or_equal:'.Carbon::today()->startOfMonth()->toDateString(),
            'notes' => 'nullable|string|max:255',
        ], ['effectiveFrom.after_or_equal' => 'Price changes cannot be backdated before the current month — past invoices must stay unchanged.']);

        $billing->setRate((float) $this->price, $this->effectiveFrom, $this->notes ?: null);
        $this->reset('notes');
        $this->dispatch('notify', message: 'New price scheduled.');
    }

    public function saveDefaults(BillingService $billing): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $this->validate([
            'defaultFee' => 'nullable|numeric|min:0|max:1000000',
            'defaultTrialMonths' => 'required|integer|min:0|max:24',
        ], [], ['defaultFee' => 'default monthly fee', 'defaultTrialMonths' => 'default free trial']);

        $billing->setDefaultPlan($this->defaultFee === '' ? null : (float) $this->defaultFee, (int) $this->defaultTrialMonths);
        $this->dispatch('notify', message: 'Default plan saved. Gyms without their own plan follow it from the next invoice.');
    }

    public function render(): View
    {
        return view('livewire.platform.pricing', [
            'current' => PricingRate::rateOn(),
            'default' => (float) config('gymai.default_price_per_member'),
            'customPlanGyms' => Gym::where(fn ($q) => $q->whereNotNull('monthly_fee')->orWhereNotNull('trial_months'))->orderBy('name')->get(['id', 'name', 'city', 'monthly_fee', 'trial_months', 'created_at']),
            'customGyms' => GymPricingOverride::with('gym:id,name,city')->activeOn(Carbon::today())->orderBy('price_per_member', 'desc')->get(),
            'rates' => PricingRate::with('creator')->orderByDesc('effective_from')->orderByDesc('id')->get(),
        ]);
    }
}
