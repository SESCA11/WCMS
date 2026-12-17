@php($accountRoleLabel = match(auth()->user()->role) { 'cs'=>'Customer Service', 'vm'=>'Vendor Management', default=>auth()->user()->vendor?->name ?: 'Mitra 3PL' })
<div class="dropdown wcms-profile-dropdown">
    <button class="wcms-header-user dropdown-toggle" type="button" data-bs-toggle="dropdown" data-bs-auto-close="true" aria-expanded="false" aria-label="Menu profil {{ auth()->user()->name }}">
        @if(auth()->user()->avatar_path)<img class="wcms-header-avatar" src="{{ asset('storage/'.auth()->user()->avatar_path) }}" alt="">
        @else<span class="wcms-header-avatar" aria-hidden="true">{{ $profileInitials ?: 'U' }}</span>@endif
        <span class="wcms-header-user-copy"><strong>{{ auth()->user()->name }}</strong><small>{{ $accountRoleLabel }}</small></span>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
    </button>
    <div class="dropdown-menu dropdown-menu-end wcms-profile-dropdown-menu">
        <div class="wcms-profile-dropdown-heading"><span>{{ $accountRoleLabel }}</span><strong>{{ auth()->user()->name }}</strong></div>
        <a class="dropdown-item" href="{{ route('profile.edit') }}"><i class="bi bi-person-gear" aria-hidden="true"></i>Pengaturan profil</a>
        <div class="dropdown-divider"></div>
        <form method="post" action="{{ route('logout') }}">@csrf<button class="dropdown-item wcms-profile-dropdown-logout" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i>Keluar</button></form>
    </div>
</div>
