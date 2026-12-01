<div>
    <x-ui.page-header title="Platform settings" subtitle="Company details printed on SaaS invoices and global switches." />

    <form wire:submit="save" class="card max-w-3xl">
        <div class="card-body grid gap-4 sm:grid-cols-2">
            <x-ui.field label="Platform name" name="settings.platform_name" required><input wire:model="settings.platform_name" class="input"></x-ui.field>
            <x-ui.field label="Support email" name="settings.support_email" required><input wire:model="settings.support_email" type="email" class="input"></x-ui.field>
            <x-ui.field label="Support phone" name="settings.support_phone"><input wire:model="settings.support_phone" class="input"></x-ui.field>
            <x-ui.field label="GST number" name="settings.gst_number"><input wire:model="settings.gst_number" class="input"></x-ui.field>
            <x-ui.field label="Company address" name="settings.company_address" class="sm:col-span-2"><textarea wire:model="settings.company_address" rows="2" class="input"></textarea></x-ui.field>
            <x-ui.field label="Invoice number prefix" name="settings.invoice_prefix" required><input wire:model="settings.invoice_prefix" class="input uppercase"></x-ui.field>
            <x-ui.field label="Invoice due in (days)" name="settings.invoice_due_days" required><input wire:model="settings.invoice_due_days" type="number" min="1" class="input"></x-ui.field>
            <x-ui.field label="New gym registrations" name="settings.allow_registrations" class="sm:col-span-2">
                <select wire:model="settings.allow_registrations" class="input"><option value="1">Open — anyone can register a gym</option><option value="0">Closed</option></select>
            </x-ui.field>
        </div>

        <div class="border-t border-gray-100 px-5 py-4 text-sm text-gray-600">
            Mobile app versions, force update and maintenance are on the <a href="{{ route('platform.app-versions') }}" class="font-medium text-indigo-600 hover:underline">App versions</a> page.
        </div>
        <div class="flex justify-end border-t border-gray-100 px-5 py-4"><button type="submit" class="btn-primary">Save settings</button></div>
    </form>
</div>
