<?php

namespace App\Livewire\Platform\Partners;

use App\Models\Partner;
use App\Models\SaasPayment;
use App\Services\PartnerService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Super admin: list, create and edit referral partners. */
#[Layout('components.layouts.platform')]
#[Title('Partners')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public bool $showForm = false;

    #[Locked]
    public ?int $editingId = null;

    public string $name = '';

    public string $contactName = '';

    public string $email = '';

    public string $phone = '';

    public string $password = '';

    public string $commissionPercent = '30';

    public string $maxTrialMonths = '3';

    public string $minMonthlyFee = '';

    public string $notes = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorizeSuperAdmin();
        $this->resetForm();
        $this->showForm = true;
    }

    public function edit(int $partnerId): void
    {
        $this->authorizeSuperAdmin();
        $partner = Partner::with('user')->findOrFail($partnerId);

        $this->resetForm();
        $this->editingId = $partner->id;
        $this->name = $partner->name;
        $this->contactName = $partner->user->name;
        $this->email = (string) $partner->user->email;
        $this->phone = (string) $partner->user->phone;
        $this->commissionPercent = (string) (float) $partner->commission_percent;
        $this->maxTrialMonths = (string) $partner->max_trial_months;
        $this->minMonthlyFee = $partner->min_monthly_fee === null ? '' : (string) (float) $partner->min_monthly_fee;
        $this->notes = (string) $partner->notes;
        $this->showForm = true;
    }

    public function save(PartnerService $partners): void
    {
        $this->authorizeSuperAdmin();
        $partner = $this->editingId ? Partner::with('user')->findOrFail($this->editingId) : null;

        $this->validate([
            'name' => 'required|string|max:120',
            'contactName' => 'required|string|max:120',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($partner?->user_id)],
            'phone' => 'nullable|string|max:20',
            'password' => [$partner ? 'nullable' : 'required', Password::min(8)],
            'commissionPercent' => 'required|numeric|min:0|max:100',
            'maxTrialMonths' => 'required|integer|min:0|max:24',
            'minMonthlyFee' => 'nullable|numeric|min:0|max:1000000',
            'notes' => 'nullable|string|max:1000',
        ], [], [
            'contactName' => 'contact name', 'commissionPercent' => 'commission', 'maxTrialMonths' => 'maximum free trial',
            'minMonthlyFee' => 'minimum monthly fee',
        ]);

        $data = [
            'name' => $this->name,
            'contact_name' => $this->contactName,
            'email' => $this->email,
            'phone' => $this->phone ?: null,
            'password' => $this->password ?: null,
            'commission_percent' => $this->commissionPercent,
            'max_trial_months' => $this->maxTrialMonths,
            'min_monthly_fee' => $this->minMonthlyFee,
            'notes' => $this->notes ?: null,
        ];

        $partner ? $partners->update($partner, $data) : $partners->create($data);

        $this->showForm = false;
        $this->dispatch('notify', message: $partner ? 'Partner updated.' : 'Partner created. Share their sign-in details and referral link.');
    }

    public function toggleActive(int $partnerId, PartnerService $partners): void
    {
        $this->authorizeSuperAdmin();
        $partner = Partner::with('user')->findOrFail($partnerId);
        $partners->setActive($partner, ! $partner->isActive());

        $this->dispatch('notify', message: $partner->isActive() ? "{$partner->name} is active again." : "{$partner->name} is deactivated: no sign-in and the link stops crediting new gyms.");
    }

    public function render(): View
    {
        $partners = Partner::with('user')
            ->withCount('gyms')
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$this->search}%")
                ->orWhere('code', 'like', "%{$this->search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%"))))
            ->latest()
            ->paginate(20);

        $received = SaasPayment::query()
            ->join('gyms', 'gyms.id', '=', 'saas_payments.gym_id')
            ->whereIn('gyms.partner_id', $partners->pluck('id'))
            ->groupBy('gyms.partner_id')
            ->selectRaw('gyms.partner_id, SUM(saas_payments.amount) as total')
            ->pluck('total', 'gyms.partner_id');

        return view('livewire.platform.partners.index', ['partners' => $partners, 'received' => $received]);
    }

    protected function resetForm(): void
    {
        $this->resetValidation();
        $this->reset('editingId', 'name', 'contactName', 'email', 'phone', 'password', 'minMonthlyFee', 'notes');
        $this->commissionPercent = (string) Partner::DEFAULT_COMMISSION_PERCENT;
        $this->maxTrialMonths = '3';
    }

    protected function authorizeSuperAdmin(): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);
    }
}
