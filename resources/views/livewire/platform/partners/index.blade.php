<div>
    <x-ui.page-header title="Partners" subtitle="Referral partners onboard gyms with their link, manage their free trial and fee, and earn commission on what those gyms pay.">
        <x-slot:actions>
            <button wire:click="create" class="btn-primary"><x-ui.icon name="plus" class="size-4" /> New partner</button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="card">
        <div class="border-b border-gray-100 p-4">
            <div class="relative">
                <x-ui.icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-gray-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Partner, contact, email or code…" class="input pl-9">
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Partner</th><th>Contact</th><th>Code</th><th>Gyms</th><th>Commission</th><th>Limits</th><th>Received</th><th>Earned</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($partners as $p)
                        @php($paid = (float) ($received[$p->id] ?? 0))
                        <tr wire:key="p-{{ $p->id }}" class="cursor-pointer" onclick="window.location='{{ route('platform.partners.show', $p->id) }}'">
                            <td class="font-medium text-gray-900">{{ $p->name }}</td>
                            <td><p>{{ $p->user->name }}</p><p class="text-xs text-gray-500">{{ $p->user->email }}{{ $p->user->phone ? ' · '.$p->user->phone : '' }}</p></td>
                            <td class="font-mono text-xs">{{ $p->code }}</td>
                            <td class="font-medium">{{ $p->gyms_count }}</td>
                            <td>{{ (float) $p->commission_percent }}%</td>
                            <td class="text-xs text-gray-600">Trial up to {{ $p->max_trial_months }} {{ Str::plural('month', $p->max_trial_months) }}<br>{{ $p->min_monthly_fee === null ? 'Any fee' : 'Fee from '.money($p->min_monthly_fee) }}</td>
                            <td>{{ money($paid, false) }}</td>
                            <td class="font-medium text-emerald-700">{{ money($p->commissionOn($paid), false) }}</td>
                            <td><x-ui.badge :color="$p->isActive() ? 'green' : 'gray'">{{ $p->isActive() ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                            <td class="space-x-3 text-right whitespace-nowrap" onclick="event.stopPropagation()">
                                <button wire:click="edit({{ $p->id }})" class="text-xs font-medium text-indigo-600 hover:underline">Edit</button>
                                <button wire:click="toggleActive({{ $p->id }})" wire:confirm="{{ $p->isActive() ? 'Deactivate this partner? They can no longer sign in and their link stops crediting new gyms.' : 'Activate this partner again?' }}" class="text-xs font-medium {{ $p->isActive() ? 'text-red-600' : 'text-emerald-600' }} hover:underline">{{ $p->isActive() ? 'Deactivate' : 'Activate' }}</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10"><x-ui.empty message="No partners yet. Create one to get a referral link." icon="users" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($partners->hasPages())<div class="border-t border-gray-100 px-4 py-3">{{ $partners->links() }}</div>@endif
    </div>

    <x-ui.modal wire-model="showForm" :title="$editingId ? 'Edit partner' : 'New partner'" max-width="2xl">
        <form wire:submit="save" class="space-y-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <x-ui.field label="Partner / business name" name="name" required class="sm:col-span-2"><input wire:model="name" class="input" placeholder="e.g. FitGrow Solutions"></x-ui.field>
                <x-ui.field label="Contact person" name="contactName" required><input wire:model="contactName" class="input"></x-ui.field>
                <x-ui.field label="Mobile" name="phone"><input wire:model="phone" class="input" inputmode="tel"></x-ui.field>
                <x-ui.field label="Sign-in email" name="email" required><input wire:model="email" type="email" class="input" autocomplete="off"></x-ui.field>
                <x-ui.field :label="$editingId ? 'New password (optional)' : 'Password'" name="password" :required="! $editingId" :hint="$editingId ? 'Leave empty to keep the current password.' : 'At least 8 characters. Share it with the partner.'">
                    <input wire:model="password" type="text" class="input" autocomplete="new-password">
                </x-ui.field>
            </div>

            <div class="rounded-xl border border-gray-200 p-4">
                <p class="text-sm font-semibold text-gray-900">Commission &amp; limits</p>
                <div class="mt-3 grid gap-4 sm:grid-cols-3">
                    <x-ui.field label="Commission (%)" name="commissionPercent" required hint="Of every payment their gyms make.">
                        <input wire:model="commissionPercent" type="number" step="0.01" min="0" max="100" class="input">
                    </x-ui.field>
                    <x-ui.field label="Max free trial (months)" name="maxTrialMonths" required hint="Longest trial they can give.">
                        <input wire:model="maxTrialMonths" type="number" min="0" max="24" class="input">
                    </x-ui.field>
                    <x-ui.field label="Min monthly fee (₹)" name="minMonthlyFee" hint="Empty = no minimum.">
                        <input wire:model="minMonthlyFee" type="number" step="0.01" min="0" class="input" placeholder="No minimum">
                    </x-ui.field>
                </div>
            </div>

            <x-ui.field label="Notes (only you see these)" name="notes"><textarea wire:model="notes" rows="2" class="input"></textarea></x-ui.field>

            <div class="flex justify-end gap-2">
                <button type="button" wire:click="$set('showForm', false)" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $editingId ? 'Save changes' : 'Create partner' }}</button>
            </div>
        </form>
    </x-ui.modal>
</div>
