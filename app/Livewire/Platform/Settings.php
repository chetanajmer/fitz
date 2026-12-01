<?php

namespace App\Livewire\Platform;

use App\Models\PlatformSetting;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.platform')]
#[Title('Platform settings')]
class Settings extends Component
{
    /** @var array<string, string> */
    public array $settings = [];

    public function mount(): void
    {
        foreach (array_keys(PlatformSetting::DEFAULTS) as $key) {
            $this->settings[$key] = (string) PlatformSetting::get($key);
        }
    }

    public function save(): void
    {
        $data = $this->validate([
            'settings.platform_name' => 'required|string|max:80',
            'settings.support_email' => 'required|email|max:255',
            'settings.support_phone' => 'nullable|string|max:20',
            'settings.invoice_prefix' => 'required|alpha_num|max:12',
            'settings.invoice_due_days' => 'required|integer|min:1|max:90',
            'settings.company_address' => 'nullable|string|max:500',
            'settings.gst_number' => 'nullable|string|max:20',
            'settings.allow_registrations' => 'required|in:0,1',
        ])['settings'];

        PlatformSetting::put($data);
        $this->dispatch('notify', message: 'Settings saved.');
    }

    public function render(): View
    {
        return view('livewire.platform.settings');
    }
}
