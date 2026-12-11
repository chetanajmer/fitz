{{-- A gym's billing state for partner lists: trial or paying, and the fee. --}}
@props(['gym'])
<div {{ $attributes }}>
    @if (! $gym->isOperational())
        <x-ui.badge :color="$gym->status->color()">{{ $gym->status->label() }}</x-ui.badge>
    @elseif ($gym->isOnTrial())
        <x-ui.badge color="blue">Free trial until {{ $gym->trialEndsOn()->format('d M Y') }}</x-ui.badge>
    @else
        <x-ui.badge color="green">Paying since {{ $gym->paidPlanStartsOn()->format('d M Y') }}</x-ui.badge>
    @endif
    <p class="mt-1 text-xs text-gray-500">{{ $gym->hasFlatFee() ? money($gym->monthlyFee()).' / month' : 'Per active member' }}</p>
</div>
