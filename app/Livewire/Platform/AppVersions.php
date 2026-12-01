<?php

namespace App\Livewire\Platform;

use App\Models\AppVersion;
use App\Services\AppVersionService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Update and maintenance settings of the two mobile apps (GET /api/v1/app/version), per platform.
 */
#[Layout('components.layouts.platform')]
#[Title('App versions')]
class AppVersions extends Component
{
    protected const VERSION_RULE = 'regex:/^\d+\.\d+\.\d+$/';

    protected const MAX_BUILD = 4294967295;

    /** @var array<string, array<string, array<string, mixed>>> forms[app][platform][field] */
    public array $forms = [];

    public bool $showConfirm = false;

    #[Locked]
    public string $confirmApp = '';

    #[Locked]
    public string $confirmPlatform = '';

    public function mount(): void
    {
        $rows = AppVersion::all()->keyBy(fn (AppVersion $row) => "{$row->app}.{$row->platform}");

        foreach (array_keys(AppVersion::APPS) as $app) {
            foreach (array_keys(AppVersion::PLATFORMS) as $platform) {
                $this->forms[$app][$platform] = $this->formFor($rows->get("{$app}.{$platform}"));
            }
        }
    }

    /**
     * Saves one app + platform. Switching on force update or maintenance for the member app
     * blocks every live member, so that asks for a confirmation first.
     */
    public function save(string $app, string $platform, bool $confirmed = false): void
    {
        abort_unless(isset(AppVersion::APPS[$app], AppVersion::PLATFORMS[$platform]), 404);

        $key = "forms.{$app}.{$platform}";
        $data = $this->validate([
            "{$key}.latest_version" => ['required', 'string', self::VERSION_RULE],
            "{$key}.latest_build" => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_BUILD],
            "{$key}.min_supported_version" => ['required', 'string', self::VERSION_RULE],
            "{$key}.min_supported_build" => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_BUILD],
            "{$key}.force_update" => ['boolean'],
            "{$key}.store_url" => ['nullable', 'url', 'max:255'],
            "{$key}.release_notes" => ['nullable', 'string', 'max:2000'],
            "{$key}.maintenance_enabled" => ['boolean'],
            "{$key}.maintenance_message" => ['nullable', 'string', 'max:255'],
        ], [
            'regex' => 'Use a version like 1.2.3.',
        ], [
            "{$key}.latest_version" => 'latest version', "{$key}.latest_build" => 'latest build',
            "{$key}.min_supported_version" => 'minimum version', "{$key}.min_supported_build" => 'minimum build',
            "{$key}.store_url" => 'store link', "{$key}.maintenance_message" => 'maintenance message',
        ])['forms'][$app][$platform];

        $data = [
            'latest_version' => $data['latest_version'],
            'latest_build' => filled($data['latest_build'] ?? null) ? (int) $data['latest_build'] : null,
            'min_supported_version' => $data['min_supported_version'],
            'min_supported_build' => filled($data['min_supported_build'] ?? null) ? (int) $data['min_supported_build'] : null,
            'force_update' => (bool) ($data['force_update'] ?? false),
            'store_url' => filled($data['store_url'] ?? null) ? $data['store_url'] : null,
            'release_notes' => filled($data['release_notes'] ?? null) ? $data['release_notes'] : null,
            'maintenance_enabled' => (bool) ($data['maintenance_enabled'] ?? false),
            'maintenance_message' => filled($data['maintenance_message'] ?? null) ? $data['maintenance_message'] : null,
        ];

        // A minimum above the latest release would force everyone to a version that does not exist.
        if ($this->minimumAboveLatest($data)) {
            $this->addError("{$key}.min_supported_version", 'The minimum cannot be higher than the latest release.');

            return;
        }

        $row = AppVersion::where('app', $app)->where('platform', $platform)->first() ?? (new AppVersion)->forceFill(['app' => $app, 'platform' => $platform]);

        $blocksMembers = ($data['force_update'] && ! $row->force_update) || ($data['maintenance_enabled'] && ! $row->maintenance_enabled);
        if ($app === 'member' && $blocksMembers && ! $confirmed) {
            $this->confirmApp = $app;
            $this->confirmPlatform = $platform;
            $this->showConfirm = true;

            return;
        }

        $row->fill($data);
        $changes = collect($row->getDirty())->except(['updated_at'])->map(fn ($new, $field) => ['from' => $row->getOriginal($field), 'to' => $new])->all();
        $row->updated_by = Auth::id();
        $row->save();

        if ($changes !== []) {
            Log::info('App version settings changed', [
                'app' => $app,
                'platform' => $platform,
                'by_user_id' => Auth::id(),
                'by_name' => Auth::user()?->name,
                'changes' => $changes,
            ]);
        }

        $this->showConfirm = false;
        $this->forms[$app][$platform] = $this->formFor($row->fresh());
        $this->dispatch('notify', message: AppVersion::APPS[$app].' ('.AppVersion::PLATFORMS[$platform].') saved. Apps see it within a few seconds.');
    }

    /**
     * What users of this app + platform will see, worded for the preview line.
     *
     * @param  array<string, mixed>  $form
     * @return array{lines: list<string>, warning: ?string}
     */
    public function preview(array $form): array
    {
        $latest = (string) ($form['latest_version'] ?? '');
        $minimum = (string) ($form['min_supported_version'] ?? '');

        if (! preg_match('/^\d+\.\d+\.\d+$/', $latest) || ! preg_match('/^\d+\.\d+\.\d+$/', $minimum)) {
            return ['lines' => [], 'warning' => null];
        }

        $withBuild = fn (string $version, mixed $build) => filled($build) ? "{$version} (build {$build})" : $version;
        $latestLabel = $withBuild($latest, $form['latest_build'] ?? null);
        $minimumLabel = $withBuild($minimum, $form['min_supported_build'] ?? null);

        $lines = [];
        if (! empty($form['maintenance_enabled'])) {
            $lines[] = 'Maintenance is ON: every user of this app sees the maintenance message.';
        }

        if (! empty($form['force_update'])) {
            $lines[] = "Force update is ON: users below {$latestLabel} must update.";
        } else {
            $lines[] = "Users below {$minimumLabel} must update.";
            if ($latestLabel !== $minimumLabel) {
                $lines[] = "Users from {$minimumLabel} up to below {$latestLabel} see an optional update.";
            }
        }

        $warning = $this->minimumAboveLatest([
            'latest_version' => $latest, 'latest_build' => filled($form['latest_build'] ?? null) ? (int) $form['latest_build'] : null,
            'min_supported_version' => $minimum, 'min_supported_build' => filled($form['min_supported_build'] ?? null) ? (int) $form['min_supported_build'] : null,
        ]) ? 'The minimum is higher than the latest release. Nobody could ever satisfy it, so this cannot be saved.' : null;

        return ['lines' => $lines, 'warning' => $warning];
    }

    /** @param  array<string, mixed>  $data */
    protected function minimumAboveLatest(array $data): bool
    {
        return app(AppVersionService::class)->isBelow(
            $data['latest_version'], $data['latest_build'], $data['min_supported_version'], $data['min_supported_build'],
        );
    }

    /** @return array<string, mixed> */
    protected function formFor(?AppVersion $row): array
    {
        return [
            'latest_version' => $row->latest_version ?? '1.0.0',
            'latest_build' => $row?->latest_build !== null ? (string) $row->latest_build : '',
            'min_supported_version' => $row->min_supported_version ?? '1.0.0',
            'min_supported_build' => $row?->min_supported_build !== null ? (string) $row->min_supported_build : '',
            'force_update' => (bool) ($row?->force_update ?? false),
            'store_url' => (string) ($row?->store_url ?? ''),
            'release_notes' => (string) ($row?->release_notes ?? ''),
            'maintenance_enabled' => (bool) ($row?->maintenance_enabled ?? false),
            'maintenance_message' => (string) ($row?->maintenance_message ?? ''),
        ];
    }

    public function render(): View
    {
        return view('livewire.platform.app-versions', [
            'rows' => AppVersion::with('updater:id,name')->get()->keyBy(fn (AppVersion $row) => "{$row->app}.{$row->platform}"),
        ]);
    }
}
