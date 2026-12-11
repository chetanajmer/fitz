<div>
    <div class="mb-4">
        <a href="{{ route('platform.partners.index') }}" class="inline-flex items-center gap-1 text-sm text-gray-500 hover:text-gray-900"><x-ui.icon name="arrow-left" class="size-4" /> All partners</a>
    </div>

    <div class="card card-body mb-6 space-y-4">
        <div class="flex flex-wrap items-center gap-2">
            <h1 class="text-xl font-semibold">{{ $p->name }}</h1>
            <x-ui.badge :color="$p->isActive() ? 'green' : 'gray'">{{ $p->isActive() ? 'Active' : 'Inactive' }}</x-ui.badge>
        </div>
        <p class="text-sm text-gray-500">
            {{ $p->user->name }} · {{ $p->user->email }}{{ $p->user->phone ? ' · '.$p->user->phone : '' }} · code <span class="font-mono">{{ $p->code }}</span>
        </p>
        <p class="text-sm text-gray-600">
            Commission <strong>{{ (float) $p->commission_percent }}%</strong> ·
            free trial up to <strong>{{ $p->max_trial_months }} {{ Str::plural('month', $p->max_trial_months) }}</strong> ·
            {{ $p->min_monthly_fee === null ? 'any monthly fee' : 'monthly fee from '.money($p->min_monthly_fee) }}
        </p>
        <div>
            <p class="label">Gym registration link</p>
            <x-partner.link :partner="$p" class="max-w-2xl" />
        </div>
        @if ($p->notes)<p class="rounded-lg bg-gray-50 p-3 text-sm text-gray-600">{{ $p->notes }}</p>@endif
    </div>

    <div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
        <x-ui.stat label="Gyms onboarded" :value="$summary['gyms']" icon="building" />
        <x-ui.stat label="On free trial" :value="$summary['on_trial']" icon="clock" color="blue" />
        <x-ui.stat label="Paying" :value="$summary['paying']" icon="check" color="green" :hint="$summary['inactive'] ? $summary['inactive'].' inactive' : null" />
        <x-ui.stat label="Payments received" :value="money($summary['received'], false)" icon="cash" color="gray" :hint="'This month '.money($summary['this_month_received'], false)" />
        <x-ui.stat label="Commission earned" :value="money($summary['commission'], false)" icon="trending" color="green" :hint="'This month '.money($summary['this_month_commission'], false)" />
    </div>

    <div class="card">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 md:flex-row md:items-center md:justify-between">
            <h2 class="card-title">Gyms</h2>
            <div class="relative w-full md:w-96">
                <x-ui.icon name="plus" class="pointer-events-none absolute top-2.5 left-3 size-4 text-gray-400" />
                <input wire:model.live.debounce.300ms="gymSearch" type="search" placeholder="Credit an existing gym: type its name…" class="input pl-9">
                @if ($candidates->isNotEmpty())
                    <div class="absolute right-0 left-0 z-20 mt-1 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-lg">
                        @foreach ($candidates as $c)
                            <button type="button" wire:click="assignGym({{ $c->id }})" wire:key="c-{{ $c->id }}" class="flex w-full items-center justify-between gap-3 px-3 py-2 text-left text-sm hover:bg-gray-50">
                                <span><span class="font-medium text-gray-900">{{ $c->name }}</span> <span class="text-xs text-gray-500">{{ $c->city }}</span></span>
                                <span class="text-xs text-gray-500">{{ $c->partner ? 'now: '.$c->partner->name : 'no partner' }}</span>
                            </button>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Gym</th><th>Owner</th><th>City</th><th>Registered</th><th>Plan</th><th>Received</th><th>Commission</th><th></th></tr></thead>
                <tbody>
                    @forelse ($gyms as $g)
                        @php($paid = (float) ($received[$g->id] ?? 0))
                        <tr wire:key="g-{{ $g->id }}">
                            <td><a href="{{ route('platform.gyms.show', $g->id) }}" class="font-medium text-gray-900 hover:text-indigo-600">{{ $g->name }}</a></td>
                            <td><p>{{ $g->owner?->name ?? '—' }}</p><p class="text-xs text-gray-500">{{ $g->owner?->login_phone ?? $g->owner?->phone }}</p></td>
                            <td>{{ $g->city ?: '—' }}</td>
                            <td class="text-gray-500">{{ $g->created_at->format('d M Y') }}</td>
                            <td><x-partner.gym-plan :gym="$g" /></td>
                            <td>{{ money($paid, false) }}</td>
                            <td class="font-medium text-emerald-700">{{ money($p->commissionOn($paid), false) }}</td>
                            <td class="text-right"><button wire:click="removeGym({{ $g->id }})" wire:confirm="Stop crediting {{ $g->name }} to {{ $p->name }}?" class="text-xs font-medium text-red-600 hover:underline">Remove</button></td>
                        </tr>
                    @empty
                        <tr><td colspan="8"><x-ui.empty message="No gyms yet. Gyms that register with the link above appear here." icon="building" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
