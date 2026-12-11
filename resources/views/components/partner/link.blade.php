{{-- A partner's referral link with a copy button. --}}
@props(['partner'])
<div x-data="{ copied: false }" {{ $attributes->merge(['class' => 'flex items-center gap-2']) }}>
    <input type="text" readonly value="{{ $partner->referralUrl() }}" class="input font-mono text-xs" x-on:focus="$el.select()">
    <button type="button" class="btn-secondary btn-sm shrink-0" x-on:click="navigator.clipboard.writeText(@js($partner->referralUrl())); copied = true; setTimeout(() => copied = false, 1500)" x-text="copied ? 'Copied' : 'Copy'">Copy</button>
</div>
