<div>
    <x-ui.page-header title="Fitnix billing" :subtitle="$gym->hasFlatFee() ? 'Your plan: a flat monthly fee, whatever your member count.' : 'You pay only for members with an active, valid membership.'" />

    <div class="card card-body mb-6 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <p class="text-xs font-medium tracking-wide text-gray-500 uppercase">Your plan</p>
            <p class="mt-1 text-2xl font-bold">{{ $gym->hasFlatFee() ? money($gym->monthlyFee()).' / month' : money($estimate['rate']).' per active member / month' }}</p>
        </div>
        @if ($gym->trialEndsOn())
            <div class="rounded-lg {{ $gym->isOnTrial() ? 'bg-blue-50 text-blue-900' : 'bg-gray-50 text-gray-700' }} px-4 py-3 text-sm">
                @if ($gym->isOnTrial())
                    <p class="font-semibold">Free trial until {{ $gym->trialEndsOn()->format('d M Y') }}</p>
                    <p>Your paid plan starts on {{ $gym->paidPlanStartsOn()->format('d M Y') }}.</p>
                @else
                    <p>Free trial ended {{ $gym->trialEndsOn()->format('d M Y') }}.</p>
                @endif
            </div>
        @endif
    </div>

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-ui.stat label="Billable members this month" :value="$estimate['members']" icon="users" :hint="'Active + valid membership in '.$estimate['period_start']->format('F')" />
        <x-ui.stat label="Estimated this month" :value="money($estimate['amount'])" icon="receipt" color="blue" :hint="match (true) {
            $estimate['on_trial'] => 'Free trial: nothing to pay this month',
            $estimate['model'] === 'flat' => 'Flat '.money($estimate['monthly_fee']).' / month'.($estimate['billed_days'] < $estimate['period_days'] ? ' · '.$estimate['billed_days'].' of '.$estimate['period_days'].' days' : ''),
            default => $estimate['members'].' × '.money($estimate['rate']).' per member'.($estimate['custom'] ? ' (your custom price)' : '').($estimate['billed_days'] < $estimate['period_days'] ? ' · '.$estimate['billed_days'].' of '.$estimate['period_days'].' days' : ''),
        }" />
        <x-ui.stat label="Outstanding balance" :value="money($outstanding)" icon="cash" :color="$outstanding > 0 ? 'red' : 'green'" :hint="$outstanding > 0 ? 'Please clear pending invoices' : 'All paid up'" />
    </div>

    <div class="card">
        <div class="card-header"><h2 class="card-title">Invoices</h2><span class="text-xs text-gray-500">Generated monthly for the previous month</span></div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Invoice</th><th>Period</th><th>Members</th><th>Rate</th><th>Total</th><th>Paid</th><th>Due date</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($invoices as $inv)
                        <tr wire:key="inv-{{ $inv->id }}">
                            <td class="font-medium">{{ $inv->invoice_number }}</td>
                            <td>{{ $inv->period_start->format('M Y') }}</td>
                            <td>{{ $inv->active_members }}</td>
                            <td>{{ $inv->rateLabel() }}@if ($inv->billedPeriodLabel())<span class="block text-xs text-gray-500">{{ $inv->billedPeriodLabel() }}</span>@endif</td>
                            <td class="font-semibold">{{ money($inv->total) }}</td>
                            <td>{{ money($inv->amount_paid) }}</td>
                            <td class="{{ $inv->isOverdue() ? 'font-medium text-red-600' : '' }}">{{ $inv->due_on->format('d M Y') }}</td>
                            <td><x-ui.badge :color="$inv->status->color()">{{ $inv->status->label() }}</x-ui.badge></td>
                            <td class="text-right"><a href="{{ route('gym.billing.invoice', $inv) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">View</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-ui.empty message="No invoices yet. Your first invoice is generated at the start of next month." icon="receipt" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($invoices->hasPages())<div class="border-t border-gray-100 px-4 py-3">{{ $invoices->links() }}</div>@endif
    </div>

    <p class="mt-4 text-xs text-gray-500">@unless ($gym->hasFlatFee())Enquiries, inactive members and members whose memberships had expired before the month are never billed. @endunless No invoice is raised for months inside a free trial; the month a trial ends in is charged by day. Invoices keep the price that applied at the time, even if pricing changes later.</p>
</div>
