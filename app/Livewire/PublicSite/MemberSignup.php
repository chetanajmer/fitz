<?php

namespace App\Livewire\PublicSite;

use App\Exceptions\ApiException;
use App\Models\City;
use App\Models\Gym;
use App\Models\Locality;
use App\Models\Member;
use App\Models\Scopes\GymScope;
use App\Services\GymProfileService;
use App\Services\MemberSignupService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Website sign-up for new members, one step at a time: city (and locality, in cities that have them)
 * → gym in that city → details → phone OTP. Each gym's public profile can be opened before choosing it. Same rules as the app sign-up (MemberSignupService): the member is created
 * pending and the gym approves them. Members at the gym's desk use the QR form instead.
 *
 * Opened from a gym's public page (/join-gym?gym={slug}) the wizard is locked to that gym: city and gym are
 * filled in, no other gym is listed and every gym-changing action is refused. An unknown or inactive slug
 * falls back to the normal city → gym flow.
 */
#[Layout('components.layouts.guest', ['split' => true])]
#[Title('Join a gym')]
class MemberSignup extends Component
{
    /** 1 city · 2 gym · 3 details · 4 verify phone · 5 done */
    #[Locked]
    public int $step = 1;

    #[Locked]
    public ?int $cityId = null;

    /** null = all localities of the city. */
    #[Locked]
    public ?int $localityId = null;

    /** The city was chosen and its localities are shown (still step 1). */
    #[Locked]
    public bool $choosingLocality = false;

    #[Locked]
    public ?int $gymId = null;

    /** Set when the member came from a gym's page: the only gym they can join here. */
    #[Locked]
    public ?int $lockedGymId = null;

    /** The gym whose profile is open in the pop-up. */
    #[Locked]
    public ?int $previewGymId = null;

    #[Locked]
    public ?string $memberCode = null;

    #[Locked]
    public ?int $memberId = null;

    public string $citySearch = '';

    public string $gymSearch = '';

    public string $localitySearch = '';

    public string $name = '';

    public string $phone = '';

    public string $email = '';

    public string $gender = '';

    public string $date_of_birth = '';

    public string $address = '';

    public string $emergency_contact_name = '';

    public string $emergency_contact_phone = '';

    public string $fitness_goal = '';

    public string $medical_notes = '';

    public string $otp = '';

    /** Honeypot — must stay empty. */
    public string $website = '';

    public function mount(): void
    {
        $slug = request()->query('gym');
        if (! is_string($slug) || $slug === '') {
            return;
        }

        $gym = Gym::operational()->where('slug', $slug)
            ->whereHas('cityRecord', fn ($q) => $q->active())
            ->first();
        if (! $gym) {
            return;
        }

        $this->lockedGymId = $gym->id;
        $this->cityId = $gym->city_id;
        $this->gymId = $gym->id;
        $this->step = 3;
    }

    public function selectCity(int $cityId): void
    {
        $this->ensureNotLocked();

        $this->cityId = City::active()->findOrFail($cityId)->id;
        $this->localityId = null;
        $this->gymId = null;
        $this->gymSearch = '';
        $this->localitySearch = '';

        // Cities with localities ask for the area first; others go straight to the gym list.
        $this->choosingLocality = $this->localities()->isNotEmpty();
        $this->step = $this->choosingLocality ? 1 : 2;
    }

    /** null = every locality of the city. */
    public function selectLocality(?int $localityId = null): void
    {
        $this->ensureNotLocked();
        abort_unless($this->cityId, 404);

        $this->localityId = $localityId === null ? null : Locality::where('city_id', $this->cityId)->findOrFail($localityId)->id;
        $this->gymSearch = '';
        $this->step = 2;
    }

    public function changeCity(): void
    {
        $this->ensureNotLocked();

        $this->reset('cityId', 'localityId', 'choosingLocality', 'gymId', 'gymSearch', 'localitySearch');
        $this->step = 1;
    }

    public function viewGym(int $gymId): void
    {
        $this->ensureNotLocked();
        abort_unless($this->cityId, 404);

        $this->previewGymId = Gym::operational()->where('city_id', $this->cityId)->findOrFail($gymId)->id;
    }

    public function closeGym(): void
    {
        $this->previewGymId = null;
    }

    public function selectGym(int $gymId): void
    {
        $this->ensureNotLocked();
        abort_unless($this->cityId, 404);

        $this->gymId = Gym::operational()->where('city_id', $this->cityId)->findOrFail($gymId)->id;
        $this->previewGymId = null;
        $this->step = 3;
    }

    public function back(): void
    {
        $this->resetValidation();
        // Locked to one gym, the details step is the first one.
        $this->step = max($this->lockedGymId ? 3 : 1, min($this->step, 4) - 1);
    }

    /** City and gym cannot be changed once the wizard is locked to a gym. */
    protected function ensureNotLocked(): void
    {
        abort_if($this->lockedGymId !== null, 404);
    }

    /** When locked, the gym being joined must be the locked one. */
    protected function ensureLockedGym(): void
    {
        abort_if($this->lockedGymId !== null && $this->gymId !== $this->lockedGymId, 404);
    }

    /** Validate the details and text an OTP to the phone. */
    public function sendOtp(MemberSignupService $signup): void
    {
        abort_unless($this->cityId && $this->gymId, 404);
        $this->ensureLockedGym();

        $this->validate($this->detailRules(), [
            'phone.regex' => 'Enter a valid 10-digit mobile number.',
            'emergency_contact_phone.regex' => 'Enter a valid phone number.',
        ]);

        if ($this->website !== '') {
            return; // silently drop bots
        }

        // Counted before the duplicate check, so its answer cannot be used to test unlimited numbers.
        $key = 'web-signup-otp:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('phone', 'Too many attempts. Please try again in a few minutes.');

            return;
        }
        RateLimiter::hit($key, 600);

        $alreadyRegistered = Member::withoutGlobalScope(GymScope::class)->where('gym_id', $this->gymId)
            ->where('phone_digits', Member::normalizePhone($this->phone))->exists();
        if ($alreadyRegistered) {
            $this->addError('phone', 'This mobile number is already registered with '.$this->gym()->name.'. Please log in to the app or contact the gym.');

            return;
        }

        try {
            $signup->sendOtp($this->phone, request()->ip());
        } catch (ApiException $e) {
            $this->addError('phone', $e->getMessage());

            return;
        }

        $this->otp = '';
        $this->step = 4;
    }

    /** Check the OTP, then create the pending member. */
    public function verify(MemberSignupService $signup): void
    {
        abort_unless($this->step === 4 && $this->cityId && $this->gymId, 404);
        $this->ensureLockedGym();

        $this->validate(['otp' => ['required', 'digits:'.(int) config('gymai.otp.length', 6)]], [], ['otp' => 'OTP']);
        $this->validate($this->detailRules());

        try {
            $token = $signup->verifyOtp($this->phone, $this->otp);
            $member = $signup->register($token, $this->cityId, $this->gymId, $this->only([
                'name', 'email', 'gender', 'date_of_birth', 'address',
                'emergency_contact_name', 'emergency_contact_phone', 'fitness_goal', 'medical_notes',
            ]));
        } catch (ApiException $e) {
            $this->addError('otp', $e->getMessage());

            return;
        }

        $this->memberCode = $member->member_code;
        $this->memberId = $member->id;
        $this->step = 5;
    }

    /** @return array<string, mixed> */
    protected function detailRules(): array
    {
        return [
            'name' => 'required|string|min:2|max:120',
            'phone' => ['required', 'regex:/^\+?[0-9\s\-]{10,15}$/'],
            'email' => 'nullable|email|max:255',
            'gender' => 'nullable|in:male,female,other',
            'date_of_birth' => 'nullable|date|before:today|after:1900-01-01',
            'address' => 'nullable|string|max:255',
            'emergency_contact_name' => 'nullable|string|max:120',
            'emergency_contact_phone' => ['nullable', 'string', 'regex:/^[0-9+\-\s]{8,20}$/'],
            'fitness_goal' => 'nullable|string|max:255',
            'medical_notes' => 'nullable|string|max:2000',
        ];
    }

    /**
     * The city's localities that have at least one gym members can join, with the number of gyms.
     *
     * @return Collection<int, Locality>
     */
    protected function localities(): Collection
    {
        return $this->cityId
            ? Locality::where('city_id', $this->cityId)
                ->whereHas('gyms', fn ($q) => $q->operational())
                ->withCount(['gyms' => fn ($q) => $q->operational()])
                ->orderBy('name')->get()
            : new Collection;
    }

    protected function city(): ?City
    {
        return $this->cityId ? City::find($this->cityId) : null;
    }

    protected function gym(): ?Gym
    {
        return $this->gymId ? Gym::find($this->gymId) : null;
    }

    public function render(): View
    {
        $search = trim($this->gymSearch);
        $cityLike = '%'.addcslashes(trim($this->citySearch), '%_\\').'%';

        return view('livewire.public-site.member-signup', [
            'cities' => $this->step === 1
                ? City::active()->withCount(['gyms' => fn ($q) => $q->operational()])
                    ->when(trim($this->citySearch) !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $cityLike)->orWhere('state', 'like', $cityLike)))
                    ->orderBy('name')->get()
                : collect(),
            'localities' => $this->step === 1 && $this->choosingLocality
                ? $this->localities()->filter(fn (Locality $l) => trim($this->localitySearch) === '' || str_contains(mb_strtolower($l->name), mb_strtolower(trim($this->localitySearch))))->values()
                : collect(),
            'cityGymCount' => $this->cityId ? Gym::operational()->where('city_id', $this->cityId)->count() : 0,
            'locality' => $this->localityId ? Locality::find($this->localityId) : null,
            'preview' => $this->previewGymId ? app(GymProfileService::class)->publicSummary(Gym::findOrFail($this->previewGymId)) : null,
            'gyms' => $this->step === 2 && $this->cityId && ! $this->lockedGymId
                ? Gym::operational()->with('locality')->where('city_id', $this->cityId)
                    ->when($this->localityId, fn ($q, $id) => $q->where('locality_id', $id))
                    ->when($search !== '', fn ($q) => $q->where('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
                    ->orderBy('name')->limit(30)->get()
                : collect(),
            'city' => $this->city(),
            'gym' => $this->gym(),
            'registrationStatus' => $this->memberId ? $this->registrationStatus() : null,
        ]);
    }

    /** Live status of the sign-up just made (the done screen polls this while it is pending). */
    protected function registrationStatus(): ?string
    {
        $member = Member::withoutGlobalScope(GymScope::class)->withTrashed()->find($this->memberId);

        return $member ? app(MemberSignupService::class)->statusOf($member) : null;
    }
}
