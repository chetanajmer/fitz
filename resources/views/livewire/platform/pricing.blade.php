<div>
    <x-ui.page-header title="Pricing" subtitle="All features included, no setup fee. Gyms pay a flat monthly fee or per active member, after a free trial." />

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6">
            <form wire:submit="saveDefaults" class="card card-body space-y-4">
                <div>
                    <h2 class="card-title">Default plan for every gym</h2>
                    <p class="mt-1 text-xs text-gray-500">Every gym follows these unless it has its own plan (set on the gym's Pricing tab).</p>
                </div>
                <x-ui.field label="Monthly fee (₹)" name="defaultFee" hint="Leave empty to bill per active member at the price below.">
                    <input wire:model="defaultFee" type="number" min="0" step="0.01" class="input" placeholder="e.g. 999">
                </x-ui.field>
                <x-ui.field label="Free trial" name="defaultTrialMonths" hint="Counted from each gym's registration date.">
                    <select wire:model="defaultTrialMonths" class="input">
                        <option value="0">No free trial</option>
                        @foreach ([1, 2, 3, 6, 12] as $months)<option value="{{ $months }}">{{ $months }} {{ Str::plural('month', $months) }}</option>@endforeach
                    </select>
                </x-ui.field>
                <button type="submit" class="btn-primary w-full">Save default plan</button>
                <p class="text-xs text-gray-500">Applies to existing and new gyms from their next invoice. Issued invoices never change.</p>
            </form>

            <div class="card card-body">
                <p class="text-xs font-medium text-gray-500 uppercase">Price per active member</p>
                <p class="mt-2 text-4xl font-bold">{{ money($current) }}</p>
                <p class="text-sm text-gray-500">per active member / month</p>
                @if ($rates->isEmpty())<p class="mt-2 text-xs text-gray-500">Using the platform default ({{ money($default) }}).</p>@endif
                @if ($defaultFee !== '')<p class="mt-2 rounded-lg bg-purple-50 p-2 text-xs text-purple-800">Not used while the default monthly fee is set: gyms pay the flat fee instead.</p>@endif
            </div>

            <form wire:submit="save" class="card card-body space-y-4">
                <h2 class="card-title">Schedule a per-member price change</h2>
                <x-ui.field label="Price per active member (₹)" name="price" required><input wire:model="price" type="number" min="0" step="0.01" class="input"></x-ui.field>
                <x-ui.field label="Effective from" name="effectiveFrom" required hint="Applies to billing months starting on/after this date."><input wire:model="effectiveFrom" type="date" class="input"></x-ui.field>
                <x-ui.field label="Note" name="notes"><input wire:model="notes" class="input" placeholder="Reason for change"></x-ui.field>
                <button type="submit" class="btn-primary w-full">Save price</button>
                <p class="text-xs text-gray-500">Existing invoices keep their original rate. Only new invoices use the new price.</p>
            </form>
        </div>

        <div class="space-y-6 lg:col-span-2">
            <div class="card">
                <div class="card-header"><h2 class="card-title">Gyms with their own plan ({{ $customPlanGyms->count() }})</h2><span class="text-xs text-gray-500">Everyone else follows the default plan</span></div>
                <ul class="divide-y divide-gray-100">
                    @forelse ($customPlanGyms as $cg)
                        <li wire:key="cp-{{ $cg->id }}" class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                            <a href="{{ route('platform.gyms.show', [$cg->id, 'tab' => 'pricing']) }}" class="min-w-0 hover:text-indigo-600"><span class="font-medium">{{ $cg->name }}</span> <span class="text-xs text-gray-500">{{ $cg->city }}</span></a>
                            <span class="shrink-0 text-right">
                                <strong>{{ $cg->hasFlatFee() ? money($cg->monthlyFee()).' / month' : 'Per member' }}</strong>{{ $cg->monthly_fee === null ? ' (default)' : '' }}
                                <span class="block text-xs text-gray-500">{{ $cg->trialMonths() ? $cg->trialMonths().' '.Str::plural('month', $cg->trialMonths()).' trial' : 'No trial' }}{{ $cg->trial_months === null ? ' (default)' : '' }}</span>
                            </span>
                        </li>
                    @empty
                        <li><x-ui.empty message="Every gym follows the default plan. Give a gym its own fee or trial from its Pricing tab." icon="tag" /></li>
                    @endforelse
                </ul>
            </div>

            <div class="card">
                <div class="card-header"><h2 class="card-title">Gyms on a custom per-member price ({{ $customGyms->count() }})</h2><span class="text-xs text-gray-500">Everyone else pays the standard price</span></div>
                <ul class="divide-y divide-gray-100">
                    @forelse ($customGyms as $o)
                        <li wire:key="cg-{{ $o->id }}" class="flex items-center justify-between gap-3 px-5 py-3 text-sm">
                            <a href="{{ route('platform.gyms.show', [$o->gym_id, 'tab' => 'pricing']) }}" class="min-w-0 hover:text-indigo-600"><span class="font-medium">{{ $o->gym?->name }}</span> <span class="text-xs text-gray-500">{{ $o->gym?->city }}</span></a>
                            <span class="shrink-0"><strong>{{ money($o->price_per_member) }}</strong> <span class="text-xs text-gray-500">{{ $o->ends_on ? 'until '.$o->ends_on->format('d M Y') : 'ongoing' }}</span></span>
                        </li>
                    @empty
                        <li><x-ui.empty message="No gym has a custom price. Set one from a gym's Pricing tab." icon="tag" /></li>
                    @endforelse
                </ul>
            </div>

        <div class="card lg:col-span-2">
            <div class="card-header"><h2 class="card-title">Price history</h2></div>
            <div class="overflow-x-auto">
                <table class="table">
                    <thead><tr><th>Price</th><th>Effective from</th><th>Note</th><th>Set by</th><th>Created</th></tr></thead>
                    <tbody>
                        @forelse ($rates as $r)
                            <tr wire:key="r-{{ $r->id }}">
                                <td class="font-semibold">{{ money($r->price_per_member) }}</td>
                                <td>
                                    {{ $r->effective_from->format('d M Y') }}
                                    @if ($r->effective_from->isFuture())<x-ui.badge color="blue">Scheduled</x-ui.badge>@endif
                                </td>
                                <td>{{ $r->notes ?: '—' }}</td>
                                <td>{{ $r->creator?->name ?? 'System' }}</td>
                                <td class="text-gray-500">{{ $r->created_at->format('d M Y') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5"><x-ui.empty message="No price changes yet." icon="tag" /></td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        </div>
    </div>
</div>
