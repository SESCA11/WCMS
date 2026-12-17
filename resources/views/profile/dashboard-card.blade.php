@php
    $dashboardProfileParts = array_values(array_filter(preg_split('/\s+/', trim(auth()->user()->name)) ?: []));
    $dashboardProfileInitials = collect(array_slice($dashboardProfileParts, 0, 2))
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
@endphp
<a class="wcms-dashboard-profile" href="{{ route('profile.edit') }}">
    @if(auth()->user()->avatar_path)
        <img src="{{ asset('storage/'.auth()->user()->avatar_path) }}" alt="" class="wcms-dashboard-profile-avatar">
    @else
        <span class="wcms-dashboard-profile-avatar" aria-hidden="true">{{ $dashboardProfileInitials ?: 'U' }}</span>
    @endif
    <span class="wcms-dashboard-profile-copy">
        <small>Profil Anda</small>
        <strong>{{ auth()->user()->name }}</strong>
        <span>{{ strtoupper(auth()->user()->role) }} · Ubah profil <i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
    </span>
    <i class="bi bi-chevron-right wcms-dashboard-profile-arrow" aria-hidden="true"></i>
</a>
