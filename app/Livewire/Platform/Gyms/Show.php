<?php

namespace App\Livewire\Platform\Gyms;

use App\Enums\DietPreference;
use App\Enums\GymStatus;
use App\Enums\MemberStatus;
use App\Models\Enquiry;
use App\Models\Gym;
use App\Models\GymPricingOverride;
use App\Models\ImpersonationToken;
use App\Models\Member;
use App\Models\Partner;
use App\Models\PlatformSetting;
use App\Models\PricingRate;
use App\Models\SaasInvoice;
use App\Models\User;
use App\Services\AccountPasswordService;
use App\Services\BillingService;
use App\Services\ImpersonationService;
use App\Services\MemberService;
use App\Services\PartnerService;
use App\Services\PlatformGymService;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.platform')]
class Show extends Component
{
    use WithPagination;

    #[Locked]
    public Gym $gym;

    #[Url(except: 'members')]
    public string $tab = 'members';

    public string $search = '';

    public string $memberFilter = '';

    public bool $showStatusModal = false;

    public string $newStatus = '';

    public string $reason = '';

    public function mount(Gym $gym): void
    {
        $this->gym = $gym;
        $this->customFrom = Carbon::today()->addMonthNoOverflow()->startOfMonth()->toDateString();
        $this->planFee = $gym->monthly_fee === null ? '' : (string) (float) $gym->monthly_fee;
        $this->planTrialMonths = $gym->trial_months === null ? '' : (string) $gym->trial_months;
        $this->partnerId = $gym->partner_id === null ? '' : (string) $gym->partner_id;
    }

    public function updatedSearch(): void
    {
        $this->resetPage('members');
    }

    public function updatedMemberFilter(): void
    {
        $this->resetPage('members');
    }

    public function openStatus(string $status): void
    {
        $this->newStatus = $status;
        $this->reason = '';
        $this->showStatusModal = true;
    }

    public function changeStatus(PlatformGymService $service): void
    {
        $this->validate([
            'newStatus' => ['required', Rule::enum(GymStatus::class)],
            'reason' => 'nullable|required_unless:newStatus,active|string|max:255',
        ]);

        $service->changeStatus($this->gym, GymStatus::from($this->newStatus), $this->reason ?: null);
        $this->showStatusModal = false;
        $this->dispatch('notify', message: "Gym is now {$this->gym->status->label()}.");
    }

    // ---- Edit a member (super admin only) --------------------------------------

    public bool $showMemberEdit = false;

    #[Locked]
    public ?int $editingMemberId = null;

    /** @var array<string, string> */
    public array $memberForm = [];

    public string $memberTrainerId = '';

    /** Member fields the super admin can edit (photo and website password stay with the gym). */
    protected const MEMBER_FIELDS = [
        'name', 'phone', 'email', 'gender', 'date_of_birth', 'blood_group', 'height_cm', 'address', 'city',
        'emergency_contact_name', 'emergency_contact_phone', 'emergency_contact_relation',
        'joining_date', 'fitness_goal', 'diet_preference', 'medical_notes', 'notes', 'status',
    ];

    public function editMember(int $memberId): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $member = Member::forGym($this->gym)->findOrFail($memberId);

        $this->resetValidation();
        $this->editingMemberId = $member->id;
        $this->memberForm = collect(self::MEMBER_FIELDS)->mapWithKeys(fn (string $field) => [$field => match (true) {
            $member->{$field} instanceof \DateTimeInterface => $member->{$field}->format('Y-m-d'),
            $member->{$field} instanceof \BackedEnum => (string) $member->{$field}->value,
            default => (string) $member->{$field},
        }])->all();
        $this->memberTrainerId = (string) $member->trainer_id;
        $this->showMemberEdit = true;
    }

    public function saveMember(MemberService $members, TenantManager $tenant): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $member = Member::forGym($this->gym)->with('user')->findOrFail((int) $this->editingMemberId);

        $this->validate([
            'memberForm.name' => 'required|string|max:120',
            'memberForm.phone' => ['required', 'string', 'min:8', 'max:20',
                Rule::unique('members', 'phone')->where('gym_id', $this->gym->id)->whereNull('deleted_at')->ignore($member->id)],
            'memberForm.email' => ['nullable', 'email', 'max:255',
                ...($member->user ? [Rule::unique('users', 'email')->ignore($member->user->id)] : [])],
            'memberForm.gender' => 'nullable|in:male,female,other',
            'memberForm.date_of_birth' => 'nullable|date|before:today',
            'memberForm.blood_group' => 'nullable|string|max:5',
            'memberForm.height_cm' => 'nullable|numeric|between:50,250',
            'memberForm.address' => 'nullable|string|max:255',
            'memberForm.city' => 'nullable|string|max:80',
            'memberForm.emergency_contact_name' => 'nullable|string|max:120',
            'memberForm.emergency_contact_phone' => 'nullable|string|max:20',
            'memberForm.emergency_contact_relation' => 'nullable|string|max:50',
            'memberForm.joining_date' => 'required|date',
            'memberForm.fitness_goal' => 'nullable|string|max:255',
            'memberForm.diet_preference' => ['nullable', Rule::enum(DietPreference::class)],
            'memberForm.medical_notes' => 'nullable|string|max:2000',
            'memberForm.notes' => 'nullable|string|max:2000',
            'memberForm.status' => ['required', Rule::enum(MemberStatus::class)],
            'memberTrainerId' => ['nullable', 'integer', Rule::exists('users', 'id')->where('gym_id', $this->gym->id)],
        ], [
            'memberForm.phone.unique' => 'Another member of this gym already uses this phone number.',
            'memberForm.email.unique' => 'Another account already uses this email.',
        ], collect(self::MEMBER_FIELDS)->mapWithKeys(fn (string $field) => ["memberForm.{$field}" => str_replace('_', ' ', $field)])->all()
            + ['memberTrainerId' => 'trainer']);

        $data = collect($this->memberForm)->only(self::MEMBER_FIELDS)->map(fn ($value) => $value === '' ? null : $value)->all();

        $tenant->runAs($this->gym, fn () => $members->update($member, $data, ['trainer_id' => $this->memberTrainerId !== '' ? (int) $this->memberTrainerId : null]));

        $this->reset('showMemberEdit', 'editingMemberId', 'memberForm', 'memberTrainerId');
        $this->dispatch('notify', message: "{$member->name} was updated.");
    }

    /** Permanently delete a member of this gym (super admin only). */
    public function deleteMember(int $memberId, PlatformGymService $gyms): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $member = Member::forGym($this->gym)->findOrFail($memberId);
        $gyms->deleteMember($member);

        $this->dispatch('notify', message: "{$member->name} was deleted permanently.");
    }

    // ---- Magic links ("login as") ---------------------------------------------

    public bool $showLink = false;

    public string $linkUrl = '';

    public string $linkFor = '';

    public function magicLink(int $userId, ImpersonationService $impersonation): void
    {
        // Only accounts belonging to this gym.
        $user = User::where('gym_id', $this->gym->id)->findOrFail($userId);
        $link = $impersonation->createLink($user, Auth::user());

        $this->linkUrl = $link['url'];
        $this->linkFor = $user->name.' ('.str_replace('_', ' ', (string) $user->getRoleNames()->first()).')';
        $this->showLink = true;
    }

    // ---- Set a password (gym admins and trainers) ------------------------------

    public bool $showPassword = false;

    #[Locked]
    public ?int $passwordUserId = null;

    public string $passwordFor = '';

    public string $newPassword = '';

    public string $newPassword_confirmation = '';

    public function openPassword(int $userId): void
    {
        $user = $this->staffAccount($userId);

        $this->resetValidation();
        $this->reset('newPassword', 'newPassword_confirmation');
        $this->passwordUserId = $user->id;
        $this->passwordFor = $user->name.' ('.($user->isGymAdmin() ? 'gym admin' : 'trainer').')';
        $this->showPassword = true;
    }

    public function savePassword(AccountPasswordService $passwords): void
    {
        $this->validate(['newPassword' => ['required', 'confirmed', Password::min(8)]], [], ['newPassword' => 'password']);

        $user = $this->staffAccount((int) $this->passwordUserId);
        $passwords->setFor($user, $this->newPassword);

        $this->reset('newPassword', 'newPassword_confirmation', 'passwordUserId', 'showPassword');
        $this->dispatch('notify', message: "Password set for {$user->name}. They were signed out everywhere and sign in with the new password.");
    }

    /** A gym admin or trainer of this gym. Members are left to their gym (OTP app, or the gym's member form). */
    protected function staffAccount(int $userId): User
    {
        $user = User::where('gym_id', $this->gym->id)->findOrFail($userId);
        abort_unless($user->isGymAdmin() || $user->isTrainer(), 403);

        return $user;
    }

    // ---- Custom pricing --------------------------------------------------------

    public string $customPrice = '';

    public string $customFrom = '';

    public string $customUntil = '';

    public string $customNotes = '';

    public function setCustomPrice(BillingService $billing): void
    {
        $this->validate([
            'customPrice' => 'required|numeric|min:0|max:10000',
            'customFrom' => 'required|date',
            'customUntil' => 'nullable|date|after_or_equal:customFrom',
            'customNotes' => 'nullable|string|max:255',
        ], [], ['customPrice' => 'price', 'customFrom' => 'start date', 'customUntil' => 'end date']);

        $billing->setCustomPrice($this->gym, (float) $this->customPrice, $this->customFrom, $this->customUntil ?: null, $this->customNotes ?: null);
        $this->reset('customPrice', 'customUntil', 'customNotes');
        $this->dispatch('notify', message: 'Custom price saved for '.$this->gym->name.'.');
    }

    public function endCustomPrice(BillingService $billing): void
    {
        $this->validate(['customFrom' => 'required|date']);
        $billing->endCustomPrice($this->gym, $this->customFrom);
        $this->dispatch('notify', message: $this->gym->name.' returns to standard pricing from '.Carbon::parse($this->customFrom)->format('d M Y').'.');
    }

    public function generateInvoice(BillingService $billing): void
    {
        $invoice = $billing->generateInvoice($this->gym, Carbon::today()->subMonthNoOverflow());
        $this->dispatch('notify', message: match (true) {
            $invoice === null => 'No invoice: last month was inside the free trial.',
            $invoice->wasRecentlyCreated => "Invoice {$invoice->invoice_number} generated.",
            default => 'Invoice for last month already exists.',
        });
    }

    // ---- Fitnix plan: flat monthly fee and free trial ---------------------------

    /** Empty = the platform default fee. */
    public string $planFee = '';

    /** Empty = the platform default trial; "0" = no free trial for this gym. */
    public string $planTrialMonths = '';

    public function savePlan(BillingService $billing): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $this->validate([
            'planFee' => 'nullable|numeric|min:0|max:1000000',
            'planTrialMonths' => 'nullable|integer|min:0|max:24',
        ], [], ['planFee' => 'monthly fee', 'planTrialMonths' => 'free trial']);

        $gym = $billing->setPlan($this->gym, $this->planFee === '' ? null : (float) $this->planFee, $this->planTrialMonths === '' ? null : (int) $this->planTrialMonths);
        $this->gym = $gym;

        $plan = $gym->hasFlatFee() ? money($gym->monthlyFee()).' / month' : 'per active member';
        $trial = $gym->trialEndsOn() ? ' Free trial until '.$gym->trialEndsOn()->format('d M Y').'.' : '';
        $this->dispatch('notify', message: "Plan saved: {$plan}.{$trial}");
    }

    // ---- Referral partner -----------------------------------------------------------

    /** Empty = no partner. */
    public string $partnerId = '';

    public function savePartner(PartnerService $partners): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $this->validate(['partnerId' => 'nullable|integer|exists:partners,id'], [], ['partnerId' => 'partner']);

        $partner = $this->partnerId === '' ? null : Partner::findOrFail((int) $this->partnerId);
        $this->gym = $partners->assignGym($this->gym, $partner);

        $this->dispatch('notify', message: $partner ? "Gym credited to {$partner->name}." : 'Gym no longer credited to a partner.');
    }

    public function render(BillingService $billing): View
    {
        $gym = $this->gym->fresh(['owner', 'partner']);
        $today = Carbon::today()->toDateString();

        // Platform view: explicitly constrained to this gym.
        $members = Member::forGym($gym)
            ->with(['latestMembership' => fn ($q) => $q->withoutGlobalScopes()])
            ->search($this->search)
            ->when($this->memberFilter === 'billable', fn ($q) => $q->where('status', 'active')->whereHas('memberships', fn ($m) => $m->withoutGlobalScopes()->valid($today)))
            ->when($this->memberFilter === 'inactive', fn ($q) => $q->where('status', 'inactive'))
            ->latest('id')
            ->paginate(20, pageName: 'members');

        return view('livewire.platform.gyms.show', [
            'g' => $gym,
            'members' => $members,
            'memberTrainers' => $this->showMemberEdit ? User::trainersOf($gym->id)->orderBy('name')->get(['id', 'name']) : collect(),
            'counts' => [
                'members' => Member::forGym($gym)->count(),
                'billable' => Member::forGym($gym)->where('status', 'active')->whereHas('memberships', fn ($m) => $m->withoutGlobalScopes()->valid($today))->count(),
                'trainers' => $gym->users()->role('trainer')->count(),
                'enquiries' => Enquiry::forGym($gym)->count(),
            ],
            'estimate' => $billing->currentMonthEstimate($gym),
            'outstanding' => $billing->outstandingFor($gym),
            'invoices' => $this->tab === 'invoices' ? SaasInvoice::where('gym_id', $gym->id)->latest('period_start')->paginate(12, pageName: 'invoices') : null,
            'accounts' => $this->tab === 'access'
                ? User::where('gym_id', $gym->id)->with('roles')->get()->reject(fn (User $u) => $u->isSuperAdmin())
                    ->sortBy(fn (User $u) => [$u->id === $gym->owner_id ? 0 : ($u->isGymAdmin() ? 1 : ($u->isTrainer() ? 2 : 3)), $u->name])->values()
                : collect(),
            'recentLinks' => $this->tab === 'access' ? ImpersonationToken::with(['user', 'creator'])->where('gym_id', $gym->id)->latest()->limit(15)->get() : collect(),
            'pricing' => $billing->rateForGym($gym),
            'standardRate' => PricingRate::rateOn(),
            'partners' => Partner::orderBy('name')->get(['id', 'name', 'status']),
            'defaultPlan' => [
                'fee' => filled(PlatformSetting::get('default_monthly_fee')) ? (float) PlatformSetting::get('default_monthly_fee') : null,
                'trial' => (int) PlatformSetting::get('default_trial_months', 0),
            ],
            'priceHistory' => $this->tab === 'pricing' ? GymPricingOverride::with('creator')->where('gym_id', $gym->id)->latest('effective_from')->latest('id')->get() : collect(),
        ])->title($gym->name);
    }
}
