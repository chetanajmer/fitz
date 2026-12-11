<?php

namespace App\Livewire\Platform\Partners;

use App\Models\Gym;
use App\Models\Partner;
use App\Services\PartnerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Super admin: one partner's link, totals and gyms; credit an existing gym to them or take one away. */
#[Layout('components.layouts.platform')]
class Show extends Component
{
    public Partner $partner;

    public string $gymSearch = '';

    public function assignGym(int $gymId, PartnerService $partners): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $gym = Gym::findOrFail($gymId);
        $partners->assignGym($gym, $this->partner);
        $this->gymSearch = '';

        $this->dispatch('notify', message: "{$gym->name} is now credited to {$this->partner->name}.");
    }

    public function removeGym(int $gymId, PartnerService $partners): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $gym = $this->partner->gyms()->findOrFail($gymId);
        $partners->assignGym($gym, null);

        $this->dispatch('notify', message: "{$gym->name} is no longer credited to {$this->partner->name}.");
    }

    public function render(PartnerService $partners): View
    {
        $partner = $this->partner->fresh('user');
        $search = trim($this->gymSearch);

        return view('livewire.platform.partners.show', [
            'p' => $partner,
            'summary' => $partners->summary($partner),
            'gyms' => $partner->gyms()->with('owner')->latest()->get(),
            'received' => $partners->receivedByGym($partner),
            'candidates' => mb_strlen($search) < 2 ? collect() : Gym::with('partner')
                ->where(fn ($q) => $q->whereNull('partner_id')->orWhere('partner_id', '!=', $partner->id))
                ->where(fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")->orWhere('phone', 'like', "%{$search}%"))
                ->orderBy('name')->limit(8)->get(),
        ])->title($partner->name.' · Partner');
    }
}
