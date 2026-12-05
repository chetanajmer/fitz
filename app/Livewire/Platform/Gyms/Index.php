<?php

namespace App\Livewire\Platform\Gyms;

use App\Models\Gym;
use App\Services\PlatformGymService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.platform')]
#[Title('Gyms')]
class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $status = '';

    public function updated(): void
    {
        $this->resetPage();
    }

    // ---- Permanent deletion (super admin only) --------------------------------------

    public bool $showDelete = false;

    #[Locked]
    public ?int $deleteGymId = null;

    /** @var array{name:string, slug:string, members:int, accounts:int} */
    #[Locked]
    public array $deleteSummary = ['name' => '', 'slug' => '', 'members' => 0, 'accounts' => 0];

    public string $confirmSlug = '';

    public function confirmDelete(int $gymId): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $gym = Gym::withCount(['users', 'members' => fn ($q) => $q->withTrashed()])->findOrFail($gymId);

        $this->resetValidation();
        $this->confirmSlug = '';
        $this->deleteGymId = $gym->id;
        $this->deleteSummary = ['name' => $gym->name, 'slug' => $gym->slug, 'members' => $gym->members_count, 'accounts' => $gym->users_count];
        $this->showDelete = true;
    }

    public function deleteGym(PlatformGymService $gyms): void
    {
        abort_unless(Auth::user()?->isSuperAdmin(), 403);

        $gym = Gym::findOrFail((int) $this->deleteGymId);

        $this->validate(
            ['confirmSlug' => ['required', Rule::in([$gym->slug])]],
            ['confirmSlug.in' => 'Type the gym slug exactly as shown to confirm.'],
            ['confirmSlug' => 'gym slug'],
        );

        $gyms->deleteGym($gym);

        $this->reset('showDelete', 'deleteGymId', 'deleteSummary', 'confirmSlug');
        $this->dispatch('notify', message: "{$gym->name} and all its data were deleted permanently.");
    }

    public function render(): View
    {
        $today = Carbon::today()->toDateString();

        $gyms = Gym::query()
            ->with('owner')
            ->withCount([
                'members',
                'members as active_members_count' => fn ($q) => $q->whereNull('deleted_at')->where('status', 'active')
                    ->whereHas('memberships', fn ($m) => $m->withoutGlobalScopes()->valid($today)),
            ])
            ->addSelect(['outstanding' => DB::table('saas_invoices')->selectRaw('COALESCE(SUM(total - amount_paid), 0)')
                ->whereColumn('saas_invoices.gym_id', 'gyms.id')->whereIn('status', ['unpaid', 'partial'])])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', "%{$this->search}%")
                ->orWhere('city', 'like', "%{$this->search}%")->orWhere('slug', 'like', "%{$this->search}%")
                ->orWhereHas('owner', fn ($o) => $o->where('email', 'like', "%{$this->search}%")->orWhere('name', 'like', "%{$this->search}%"))))
            ->when($this->status !== '', fn ($q) => $q->where('status', $this->status))
            ->latest()
            ->paginate(20);

        return view('livewire.platform.gyms.index', ['gyms' => $gyms]);
    }
}
