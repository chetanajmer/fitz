<div>
    <x-ui.page-header title="Gyms" :subtitle="$gyms->total().' registered gyms'" />

    <div class="card">
        <div class="flex flex-col gap-3 border-b border-gray-100 p-4 md:flex-row">
            <div class="relative flex-1">
                <x-ui.icon name="search" class="pointer-events-none absolute top-2.5 left-3 size-4 text-gray-400" />
                <input wire:model.live.debounce.300ms="search" type="search" placeholder="Gym, city, slug or owner…" class="input pl-9">
            </div>
            <select wire:model.live="status" class="input md:w-44">
                <option value="">All statuses</option>
                @foreach (\App\Enums\GymStatus::options() as $v => $l)<option value="{{ $v }}">{{ $l }}</option>@endforeach
            </select>
        </div>
        <div class="overflow-x-auto">
            <table class="table">
                <thead><tr><th>Gym</th><th>Owner</th><th>City</th><th>Members</th><th>Active (billable)</th><th>Outstanding</th><th>Status</th><th>Joined</th><th></th></tr></thead>
                <tbody>
                    @forelse ($gyms as $g)
                        <tr wire:key="g-{{ $g->id }}" class="cursor-pointer" onclick="window.location='{{ route('platform.gyms.show', $g->id) }}'">
                            <td><p class="font-medium text-gray-900">{{ $g->name }}</p><p class="text-xs text-gray-500">/{{ $g->slug }}</p></td>
                            <td><p>{{ $g->owner?->name ?? '—' }}</p><p class="text-xs text-gray-500">{{ $g->owner?->email }}</p></td>
                            <td>{{ $g->city ?: '—' }}</td>
                            <td>{{ $g->members_count }}</td>
                            <td class="font-medium">{{ $g->active_members_count }}</td>
                            <td class="{{ $g->outstanding > 0 ? 'font-medium text-red-600' : 'text-gray-500' }}">{{ money($g->outstanding, false) }}</td>
                            <td><x-ui.badge :color="$g->status->color()">{{ $g->status->label() }}</x-ui.badge></td>
                            <td class="text-gray-500">{{ $g->created_at->format('d M Y') }}</td>
                            <td class="text-right" onclick="event.stopPropagation()">
                                <button wire:click="confirmDelete({{ $g->id }})" class="text-xs font-medium text-red-600 hover:underline">Delete</button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9"><x-ui.empty message="No gyms found." icon="building" /></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if ($gyms->hasPages())<div class="border-t border-gray-100 px-4 py-3">{{ $gyms->links() }}</div>@endif
    </div>

    <x-ui.modal wire-model="showDelete" :title="'Delete '.$deleteSummary['name'].'?'" max-width="md">
        <form wire:submit="deleteGym" class="space-y-4">
            <div class="rounded-lg bg-red-50 p-3 text-sm text-red-800">
                <p class="font-medium">This permanently deletes the gym and cannot be undone.</p>
                <p class="mt-1">{{ $deleteSummary['members'] }} member(s), {{ $deleteSummary['accounts'] }} login account(s) (gym admins, trainers and member portal logins), plans, payments, attendance, enquiries, invoices and uploaded photos are all removed. Everyone is signed out of the apps.</p>
            </div>
            <p class="text-sm text-gray-600">To keep the data instead, use <strong>Deactivate</strong> on the gym's page.</p>
            <x-ui.field :label="'Type the gym slug ('.$deleteSummary['slug'].') to confirm'" name="confirmSlug" required>
                <input wire:model="confirmSlug" class="input" autocomplete="off" placeholder="{{ $deleteSummary['slug'] }}">
            </x-ui.field>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="$set('showDelete', false)" class="btn-secondary">Cancel</button>
                <button type="submit" class="btn-danger" wire:loading.attr="disabled" wire:target="deleteGym">Delete permanently</button>
            </div>
        </form>
    </x-ui.modal>
</div>
