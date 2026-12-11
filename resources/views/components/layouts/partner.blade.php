@props(['title' => null])
<x-layouts.panel :title="$title" brand-name="Fitnix Partner" :brand-sub="auth()->user()->partner?->name" account-route="partner.account">
    <x-slot:nav>
        <a href="{{ route('partner.dashboard') }}" class="nav-link {{ request()->routeIs('partner.dashboard') ? 'nav-link-active' : '' }}">
            <x-ui.icon name="home" /> <span class="flex-1">Dashboard</span>
        </a>
        <a href="{{ route('partner.account') }}" class="nav-link {{ request()->routeIs('partner.account') ? 'nav-link-active' : '' }}">
            <x-ui.icon name="user" /> <span class="flex-1">My account</span>
        </a>
    </x-slot:nav>
    {{ $slot }}
</x-layouts.panel>
