<div>
    <x-ui.page-header title="App versions" subtitle="Update prompts and maintenance for each mobile app. Apps read this from GET /api/v1/app/version on launch." />

    <div class="mb-6 rounded-xl border border-gray-200 bg-gray-50 p-4 text-sm text-gray-700">
        Raise <strong>latest</strong> after a new build is live in the store: older apps get an optional update prompt.
        Raise <strong>minimum</strong> (or switch on <strong>force update</strong>) to block older apps until they update.
        The <strong>build</strong> is the Android versionCode (yyMMddHH). It only counts when the app sends one and the versions are equal; the member app does not send it.
    </div>

    @foreach (\App\Models\AppVersion::APPS as $app => $appLabel)
        <section wire:key="app-{{ $app }}" class="mb-8">
            <div class="mb-3 flex flex-wrap items-baseline gap-x-3">
                <h2 class="text-lg font-semibold">{{ $appLabel }}</h2>
                <span class="font-mono text-xs text-gray-500">{{ $app === 'member' ? 'in.fitnix.app' : 'in.fitnix.admin' }}</span>
                @if ($app === 'member')<x-ui.badge color="green">Live on Google Play</x-ui.badge>@endif
            </div>

            <div class="grid gap-6 lg:grid-cols-2">
                @foreach (\App\Models\AppVersion::PLATFORMS as $platform => $platformLabel)
                    @php
                        $key = "forms.{$app}.{$platform}";
                        $preview = $this->preview($forms[$app][$platform]);
                        $row = $rows->get("{$app}.{$platform}");
                    @endphp
                    <form wire:key="form-{{ $app }}-{{ $platform }}" wire:submit="save('{{ $app }}', '{{ $platform }}')" class="card">
                        <div class="card-header">
                            <h3 class="card-title">{{ $platformLabel }}</h3>
                            <span class="text-xs text-gray-500">
                                @if ($row?->updated_by)
                                    Saved by {{ $row->updater?->name ?? 'a removed user' }} · {{ $row->updated_at->format('d M Y, h:i A') }}
                                @elseif (! $row)
                                    Not saved yet
                                @endif
                            </span>
                        </div>
                        <div class="card-body space-y-4">
                            <div class="grid grid-cols-2 gap-3">
                                <x-ui.field label="Latest version" :name="$key.'.latest_version'" required><input wire:model.blur="{{ $key }}.latest_version" class="input font-mono" placeholder="1.0.0"></x-ui.field>
                                <x-ui.field label="Latest build" :name="$key.'.latest_build'"><input wire:model.blur="{{ $key }}.latest_build" type="number" min="1" class="input font-mono" placeholder="Optional"></x-ui.field>
                                <x-ui.field label="Minimum supported version" :name="$key.'.min_supported_version'" required><input wire:model.blur="{{ $key }}.min_supported_version" class="input font-mono" placeholder="1.0.0"></x-ui.field>
                                <x-ui.field label="Minimum build" :name="$key.'.min_supported_build'"><input wire:model.blur="{{ $key }}.min_supported_build" type="number" min="1" class="input font-mono" placeholder="Optional"></x-ui.field>
                            </div>

                            <label class="flex items-start gap-3 text-sm">
                                <input wire:model.live="{{ $key }}.force_update" type="checkbox" class="mt-0.5 rounded border-gray-300 text-indigo-600">
                                <span><span class="font-medium">Force update</span><span class="block text-xs text-gray-500">Everyone below the latest version must update, not only those below the minimum.</span></span>
                            </label>

                            <x-ui.field label="Store link" :name="$key.'.store_url'"><input wire:model="{{ $key }}.store_url" type="url" class="input" placeholder="https://…"></x-ui.field>
                            <x-ui.field label="Release notes" :name="$key.'.release_notes'"><textarea wire:model="{{ $key }}.release_notes" rows="2" class="input"></textarea></x-ui.field>

                            <div class="space-y-3 rounded-lg border border-gray-200 p-3">
                                <label class="flex items-start gap-3 text-sm">
                                    <input wire:model.live="{{ $key }}.maintenance_enabled" type="checkbox" class="mt-0.5 rounded border-gray-300 text-red-600">
                                    <span><span class="font-medium">Maintenance mode</span><span class="block text-xs text-gray-500">The app shows the message below instead of working.</span></span>
                                </label>
                                <x-ui.field label="Maintenance message" :name="$key.'.maintenance_message'"><input wire:model="{{ $key }}.maintenance_message" class="input" placeholder="We'll be back shortly."></x-ui.field>
                            </div>

                            @if ($preview['lines'] !== [] || $preview['warning'])
                                <div class="space-y-1 rounded-lg bg-indigo-50 p-3 text-sm text-indigo-900">
                                    @foreach ($preview['lines'] as $line)<p>{{ $line }}</p>@endforeach
                                </div>
                            @endif
                            @if ($preview['warning'])
                                <p class="rounded-lg bg-red-50 p-3 text-sm text-red-700">{{ $preview['warning'] }}</p>
                            @endif
                        </div>
                        <div class="flex justify-end border-t border-gray-100 px-5 py-4">
                            <button type="submit" class="btn-primary" wire:loading.attr="disabled">Save {{ $platformLabel }}</button>
                        </div>
                    </form>
                @endforeach
            </div>
        </section>
    @endforeach

    <x-ui.modal wire-model="showConfirm" title="Block the live member app?" max-width="md">
        <div class="space-y-4">
            <p class="text-sm text-gray-700">
                You are switching on
                @if ($confirmApp && ($forms[$confirmApp][$confirmPlatform]['maintenance_enabled'] ?? false)) <strong>maintenance mode</strong>@endif
                @if ($confirmApp && ($forms[$confirmApp][$confirmPlatform]['maintenance_enabled'] ?? false) && ($forms[$confirmApp][$confirmPlatform]['force_update'] ?? false)) and @endif
                @if ($confirmApp && ($forms[$confirmApp][$confirmPlatform]['force_update'] ?? false)) <strong>force update</strong>@endif
                for the <strong>Fitnix member app ({{ \App\Models\AppVersion::PLATFORMS[$confirmPlatform] ?? '' }})</strong>.
                Every member who opens the app is blocked until {{ ($forms[$confirmApp][$confirmPlatform]['maintenance_enabled'] ?? false) ? 'you switch it off' : 'they update from the store' }}.
            </p>
            <div class="flex justify-end gap-2">
                <button type="button" wire:click="$set('showConfirm', false)" class="btn-secondary">Cancel</button>
                @if ($confirmApp)
                    <button type="button" wire:click="save('{{ $confirmApp }}', '{{ $confirmPlatform }}', true)" class="btn-danger" wire:loading.attr="disabled">Yes, switch it on</button>
                @endif
            </div>
        </div>
    </x-ui.modal>
</div>
