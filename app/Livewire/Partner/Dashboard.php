<?php

namespace App\Livewire\Partner;

use App\Models\Gym;
use App\Models\Partner;
use App\Models\PlatformSetting;
use App\Services\PartnerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Partner panel: the partner's referral link, totals and commission, and the gyms they onboarded, with the free
 * trial and monthly fee of each gym (within the partner's limits).
 */
#[Layout('components.layouts.partner')]
#[Title('Partner dashboard')]
class Dashboard extends Component
{
    public bool $showPlan = false;

    #[Locked]
    public ?int $planGymId = null;

    public string $monthlyFee = '';

    public string $trialMonths = '';

    public function editPlan(int $gymId): void
    {
        $gym = $this->partner()->gyms()->findOrFail($gymId);

        $this->resetValidation();
        $this->planGymId = $gym->id;
        $this->monthlyFee = $gym->monthly_fee === null ? '' : (string) (float) $gym->monthly_fee;
        $this->trialMonths = (string) $gym->trialMonths();
        $this->showPlan = true;
    }

    public function savePlan(PartnerService $partners): void
    {
        $partner = $this->partner();
        $gym = $partner->gyms()->findOrFail((int) $this->planGymId);

        $this->validate([
            'monthlyFee' => 'nullable|numeric|min:'.(float) $partner->min_monthly_fee.'|max:1000000',
            'trialMonths' => 'required|integer|min:0|max:'.$partner->max_trial_months,
        ], [
            'monthlyFee.min' => 'The monthly fee must be at least '.money((float) $partner->min_monthly_fee).'.',
            'trialMonths.max' => "You can give at most {$partner->max_trial_months} ".str('month')->plural($partner->max_trial_months).' of free trial.',
        ], ['monthlyFee' => 'monthly fee', 'trialMonths' => 'free trial']);

        $gym = $partners->setGymPlan($partner, $gym, $this->monthlyFee === '' ? null : (float) $this->monthlyFee, (int) $this->trialMonths);

        $this->showPlan = false;
        $plan = $gym->hasFlatFee() ? money($gym->monthlyFee()).' / month' : 'per active member';
        $trial = $gym->isOnTrial() ? ' Free trial until '.$gym->trialEndsOn()->format('d M Y').'.' : '';
        $this->dispatch('notify', message: "{$gym->name}: {$plan}.{$trial}");
    }

    public function render(PartnerService $partners): View
    {
        $partner = $this->partner();
        $default = PlatformSetting::get('default_monthly_fee');

        return view('livewire.partner.dashboard', [
            'partner' => $partner,
            'summary' => $partners->summary($partner),
            'gyms' => $partner->gyms()->with('owner')->latest()->get(),
            'received' => $partners->receivedByGym($partner),
            'planGym' => $this->planGymId ? Gym::find($this->planGymId) : null,
            'defaultFeeLabel' => $default === null || $default === '' ? 'per active member' : money((float) $default).' / month',
        ]);
    }

    protected function partner(): Partner
    {
        $partner = Auth::user()?->partner;
        abort_unless($partner?->isActive(), 403);

        return $partner;
    }
}
