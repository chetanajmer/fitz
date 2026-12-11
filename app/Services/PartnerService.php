<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Gym;
use App\Models\Partner;
use App\Models\PlatformSetting;
use App\Models\SaasPayment;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Referral partners: creating them (with their partner-panel login), crediting gyms to them, letting them set
 * the free trial and monthly fee of their gyms within their limits, and working out their commission.
 * Commission is commission_percent of the Fitnix payments received from the partner's gyms.
 */
class PartnerService
{
    public function __construct(protected BillingService $billing) {}

    /**
     * @param  array{name:string, contact_name:string, email:string, phone?:?string, password:string, commission_percent:float|int|string, max_trial_months:int|string, min_monthly_fee?:float|int|string|null, notes?:?string}  $data
     */
    public function create(array $data): Partner
    {
        return DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['contact_name'],
                'email' => strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => $data['password'],
                'status' => 'active',
            ]);
            $user->assignRole(Role::Partner->value);

            $partner = new Partner($this->terms($data));
            $partner->user_id = $user->id;
            $partner->code = Partner::generateCode();
            $partner->status = 'active';
            $partner->save();

            return $partner;
        });
    }

    /**
     * @param  array{name:string, contact_name:string, email:string, phone?:?string, password?:?string, commission_percent:float|int|string, max_trial_months:int|string, min_monthly_fee?:float|int|string|null, notes?:?string}  $data
     */
    public function update(Partner $partner, array $data): Partner
    {
        return DB::transaction(function () use ($partner, $data) {
            $partner->update($this->terms($data));

            $user = $partner->user;
            $user->fill(['name' => $data['contact_name'], 'email' => strtolower($data['email']), 'phone' => $data['phone'] ?? null]);
            if (filled($data['password'] ?? null)) {
                $user->password = $data['password'];
            }
            $user->save();

            return $partner;
        });
    }

    /** An inactive partner cannot sign in and their link no longer credits new gyms. Their gyms stay credited. */
    public function setActive(Partner $partner, bool $active): void
    {
        DB::transaction(function () use ($partner, $active) {
            $partner->forceFill(['status' => $active ? 'active' : 'inactive'])->save();
            $partner->user->forceFill(['status' => $active ? 'active' : 'inactive'])->save();

            if (! $active) {
                $partner->user->tokens()->delete();
            }
        });
    }

    /** Credit a gym to a partner, or take the credit away (null). */
    public function assignGym(Gym $gym, ?Partner $partner): Gym
    {
        $gym->forceFill(['partner_id' => $partner?->id])->save();

        return $gym;
    }

    /**
     * A partner sets the free trial (months from registration) and the monthly fee of one of their gyms.
     * Null means the platform default. Throws a validation error outside the partner's limits.
     */
    public function setGymPlan(Partner $partner, Gym $gym, ?float $monthlyFee, ?int $trialMonths): Gym
    {
        abort_unless($gym->partner_id === $partner->id, 404);

        $errors = [];
        $trial = $trialMonths ?? (int) PlatformSetting::get('default_trial_months', 0);
        if ($trial > $partner->max_trial_months) {
            $errors['trialMonths'] = "You can give at most {$partner->max_trial_months} ".str('month')->plural($partner->max_trial_months).' of free trial.';
        }

        $minimum = $partner->min_monthly_fee === null ? null : (float) $partner->min_monthly_fee;
        if ($minimum !== null && $monthlyFee !== null && $monthlyFee < $minimum) {
            $errors['monthlyFee'] = 'The monthly fee must be at least '.money($minimum).'.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $this->billing->setPlan($gym, $monthlyFee, $trialMonths);
    }

    /**
     * Totals for a partner: gyms onboarded, on free trial, paying, payments received and commission earned.
     *
     * @return array{gyms:int, on_trial:int, paying:int, inactive:int, received:float, commission:float, this_month_received:float, this_month_commission:float}
     */
    public function summary(Partner $partner): array
    {
        $gyms = $partner->gyms()->get();
        $payments = SaasPayment::whereIn('gym_id', $gyms->modelKeys());
        $received = (float) (clone $payments)->sum('amount');
        $thisMonth = (float) (clone $payments)->where('paid_at', '>=', now()->startOfMonth())->sum('amount');

        return [
            'gyms' => $gyms->count(),
            'on_trial' => $gyms->filter(fn (Gym $gym) => $gym->isOperational() && $gym->isOnTrial())->count(),
            'paying' => $gyms->filter(fn (Gym $gym) => $gym->isOperational() && ! $gym->isOnTrial())->count(),
            'inactive' => $gyms->reject(fn (Gym $gym) => $gym->isOperational())->count(),
            'received' => $received,
            'commission' => $partner->commissionOn($received),
            'this_month_received' => $thisMonth,
            'this_month_commission' => $partner->commissionOn($thisMonth),
        ];
    }

    /**
     * Payments received per gym of the partner, keyed by gym id.
     *
     * @return Collection<int, float>
     */
    public function receivedByGym(Partner $partner): Collection
    {
        return SaasPayment::whereIn('gym_id', $partner->gyms()->select('id'))
            ->groupBy('gym_id')
            ->selectRaw('gym_id, SUM(amount) as total')
            ->pluck('total', 'gym_id')
            ->map(fn ($total) => (float) $total);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{name:string, commission_percent:float, max_trial_months:int, min_monthly_fee:?float, notes:?string}
     */
    protected function terms(array $data): array
    {
        $minimumFee = $data['min_monthly_fee'] ?? null;

        return [
            'name' => $data['name'],
            'commission_percent' => (float) $data['commission_percent'],
            'max_trial_months' => (int) $data['max_trial_months'],
            'min_monthly_fee' => $minimumFee === null || $minimumFee === '' ? null : (float) $minimumFee,
            'notes' => $data['notes'] ?? null,
        ];
    }
}
