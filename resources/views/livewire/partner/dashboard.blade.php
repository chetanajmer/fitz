<div>
    <x-ui.page-header :title="$partner->name" subtitle="Share your link with gym owners. Every gym that registers with it is credited to you." />

    <div class="card card-body mb-6 space-y-3">
        <div>
            <p class="label">Your gym registration link</p>
            <x-partner.link :partner="$partner" class="max-w-2xl" />
        </div>
        <p class="text-sm text-gray-600">
            You earn <strong>{{ (float) $partner->commission_percent }}%</strong> of every Fitnix payment from your gyms.
            You can give a free trial of up to <strong>{{ $partner->max_trial_months }} {{ Str::plural('month', $partner->max_trial_months) }}</strong>{{ $partner->min_monthly_fee === null ? '' : ' and set a monthly fee from '.money($partner->min_monthly_fee) }}.
        </p>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
        <x-ui.stat label="Gyms onboarded" :value="$summary['gyms']" icon="building" />
        <x-ui.stat label="On free trial" :value="$summary['on_trial']" icon="clock" color="blue" />
        <x-ui.stat label="Paying" :value="$summary['paying']" icon="check" color="green" :hint="$summary['inactive'] ? $summary['inactive'].' inactive' : null" />
        <x-ui.stat label="Gym payments" :value="money($summary['received'], false)" icon="cash" color="gray" :hint="'This month '.money($summary['this_month_received'], false)" />
        <x-ui.stat label="Your commission" :value="money($summary['commission'], false)" icon="trending" color="green" :hint="'This month '.money($summary['this_month_commission'], false)" />
    </div>

    <div class="card">
        <div class="border-b border-gray-100 p-4"><h2 class="card-title">Your gyms</h2></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Gym</th><th>Owner</th><th>City</th><th>Registered</th><th>Plan</th><th>Paid to Fitnix</th><th>Your commission</th><th></th></tr></thead>
                <tbody>
                    @forelse ($gyms as $g)
                        @php($paid = (float) ($received[$g->id] ?? 0))
                        <tr wire:key="g-{{ $g->id }}">
                            <td class="font-medium text-gray-900">{{ $g->name }}</td>
                            <td><p>{{ $g->owner?->name ?? '—' }}</p><p class="text-xs text-gray-500">{{ $g->owner?->login_phone ?? $g->owner?->phone }}</p></td>
                            <td>{{ $g->city ?: '—' }}</td>
                            <td class="text-gray-500">{{ $g->created_at->format('d M Y') }}</td>
                            <td><x-partner.gym-plan :gym="$g" /></td>
                            <td>{{ money($paid, false) }}</td>
                            <td class="font-medium text-emerald-700">{{ money($partner->commissionOn($paid), false) }}</td>
                            <td class="text-right"><button wire:click="editPlan({{ $g->id }})" class="btn-secondary btn-sm">Trial &amp; fee</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-ui.empty message="No gyms yet. Share your link to onboard your first gym." icon="building" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <x-ui.modal wire-model="showPlan" :title="($planGym?->name ?? 'Gym').': trial & fee'" max-width="md">
        <form wire:submit="savePlan" class="space-y-4">
            <x-ui.field label="Free trial" name="trialMonths" required :hint="$planGym ? 'Counted from registration ('.$planGym->created_at->format('d M Y').').' : null">
                <select wire:model="trialMonths" class="input">
                    <option value="0">No free trial</option>
                    @foreach (range(1, max(1, $partner->max_trial_months)) as $months)
                        @if ($months <= $partner->max_trial_months)<option value="{{ $months }}">{{ $months }} {{ Str::plural('month', $months) }}</option>@endif
                    @endforeach
                </select>
            </x-ui.field>
            <x-ui.field label="Monthly fee (₹)" name="monthlyFee" :hint="'Empty = Fitnix standard ('.$defaultFeeLabel.')'.($partner->min_monthly_fee === null ? '' : '. Minimum '.money($partner->min_monthly_fee).'.')">
                <input wire:model="monthlyFee" type="number" step="0.01" min="{{ (float) $partner->min_monthly_fee }}" class="input" placeholder="Standard: {{ $defaultFeeLabel }}">
            </x-ui.field>
            <p class="rounded-lg bg-gray-50 p-3 text-xs text-gray-600">Changes apply to invoices generated from now on. The month a trial ends in is charged by day.</p>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="$set('showPlan', false)" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="savePlan">Save</button>
            </div>
        </form>
    </x-ui.modal>
</div>
