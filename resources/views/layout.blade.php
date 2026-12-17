<!doctype html>
@php
    $sidebarTaskCounts = function_exists('wcmsSidebarTaskCounts') ? wcmsSidebarTaskCounts(auth()->user()) : [];
@endphp
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="{{ asset('css/wcms-vendors.css') }}?v=20261210-1" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link href="{{ asset('css/wcms-global.css') }}" rel="stylesheet">
    <link href="{{ asset('css/notifications.css') }}" rel="stylesheet">
    <link href="{{ asset('css/evidence-accordion.css') }}" rel="stylesheet">
    <link href="{{ asset('css/complaint-report-inbox.css') }}" rel="stylesheet">
    @if(request()->routeIs('dashboard'))
        <link href="{{ asset('css/dashboard-filters.css') }}" rel="stylesheet">
    @endif
    @if(request()->routeIs('complaints.show', 'vm.complaints.review', '3pl.complaints', '3pl.monitoring', '3pl.handling.show', 'reports.complaint.show'))
        <link href="{{ asset('css/activity-timeline.css') }}" rel="stylesheet">
    @endif
    @if(auth()->user()->role === 'vm')
        <link href="{{ asset('css/dashboard-vm.css') }}" rel="stylesheet">
        <link href="{{ asset('css/vm-enterprise.css') }}" rel="stylesheet">
    @endif
    @if(auth()->user()->role === 'vm' && request()->routeIs('vendors.index'))
        <link href="{{ asset('css/vendor-admin.css') }}" rel="stylesheet">
    @endif
    @if(auth()->user()->role === 'vm' && request()->routeIs('users.index'))
        <link href="{{ asset('css/user-admin.css') }}" rel="stylesheet">
    @endif
    @if(auth()->user()->role === 'vm' && request()->routeIs('dashboard'))
        <link href="{{ asset('css/dashboard-vm-modern.css') }}" rel="stylesheet">
    @endif
    @if(auth()->user()->role === 'cs')
        <link href="{{ asset('css/cs-interface.css') }}?v=20261127-2" rel="stylesheet">
    @endif
    @if(auth()->user()->role === 'cs' && request()->routeIs('dashboard'))
        <link href="{{ asset('css/dashboard-cs.css') }}?v=20261117-1" rel="stylesheet">
    @endif
    @if(auth()->user()->role === '3pl')
        <link href="{{ asset('css/3pl-redesign.css') }}?v=20261117-1" rel="stylesheet">
        <link href="{{ asset('css/3pl-interface.css') }}?v=20261117-1" rel="stylesheet">
    @endif
    @if(auth()->user()->role === '3pl' && request()->routeIs('dashboard'))
        <link href="{{ asset('css/dashboard-3pl.css') }}?v=20261117-1" rel="stylesheet">
    @endif
    @if(auth()->user()->role === '3pl' && request()->routeIs('3pl.monitoring', '3pl.complaints'))
        <link href="{{ asset('css/3pl-complaint-list.css') }}?v=20261117-1" rel="stylesheet">
    @endif
    @if(auth()->user()->role === '3pl')
        <link href="{{ asset('css/3pl-final-polish.css') }}?v=20261127-3" rel="stylesheet">
    @endif
    @if(request()->routeIs('complaints.create', 'complaints.edit', 'complaints.import'))
        <link href="{{ asset('css/complaint-create.css') }}" rel="stylesheet">
    @endif
    @if(request()->routeIs('complaints.list', 'vm.verification', 'vm.monitoring', 'complaints.monitoring', '3pl.complaints'))
        <link href="{{ asset('css/complaint-list.css') }}" rel="stylesheet">
    @endif
    @if(request()->routeIs('complaints.monitoring', 'vm.monitoring', 'complaints.followup.index', 'complaints.list'))
        <link href="{{ asset('css/complaint-monitoring.css') }}" rel="stylesheet">
    @endif
    @if(request()->routeIs('complaints.show', 'vm.complaints.review', '3pl.complaints', '3pl.monitoring', '3pl.handling.show'))
        <link href="{{ asset('css/complaint-detail.css') }}?v=20261214-1" rel="stylesheet">
    @endif
    @if(request()->routeIs('customer-followups.index'))
        <link href="{{ asset('css/customer-followups.css') }}?v=20261214-1" rel="stylesheet">
    @endif
    @if(request()->routeIs('vm.complaints.review'))
        <link href="{{ asset('css/complaint-review.css') }}" rel="stylesheet">
    @endif
    @if(request()->routeIs('reports.index'))
        <link href="{{ asset('css/reports.css') }}" rel="stylesheet">
    @endif
    <link href="{{ asset('css/profile-card.css') }}" rel="stylesheet">
    <link href="{{ asset('css/wcms-sidebar.css') }}" rel="stylesheet">
    {{-- Drawer behavior and collapse states are shared by every role. Keep this
         loaded after the sidebar skin so mobile close/backdrop rules win. --}}
    <link href="{{ asset('css/sidebar-toggle.css') }}" rel="stylesheet">
    <link href="{{ asset('css/wcms-enterprise.css') }}" rel="stylesheet">
    <link href="{{ asset('css/wcms-form-validation.css') }}?v=20261127-1" rel="stylesheet">
    <link href="{{ asset('css/wcms-layout-structure.css') }}?v=20261117-1" rel="stylesheet">
    @if(auth()->user()->role === 'vm')
        <link href="{{ asset('css/vm-ui-polish.css') }}?v=20261117-3" rel="stylesheet">
    @endif
    @if(in_array(auth()->user()->role, ['cs', 'vm', '3pl'], true))
        <link href="{{ asset('css/wcms-role-polish.css') }}?v=20261117-1" rel="stylesheet">
    @endif
    <link href="{{ asset('css/wcms-ui-audit.css') }}?v=20261128-2" rel="stylesheet">
    @if(auth()->user()->role === 'cs')
        <link href="{{ asset('css/cs-bootstrap-fix.css') }}?v=20261207-1" rel="stylesheet">
    @endif
    @if(auth()->user()->role === '3pl')
        @if(request()->routeIs('reports.index'))
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link href="https://fonts.googleapis.com/css2?family=Lato:wght@400;700;900&display=swap" rel="stylesheet">
        @endif
        <link href="{{ asset('css/3pl-bootstrap-fix.css') }}?v=20261207-1" rel="stylesheet">
        @if(request()->routeIs('3pl.monitoring'))
            <link href="{{ asset('css/3pl-monitoring-redesign.css') }}?v=20261207-1" rel="stylesheet">
        @endif
        @if(request()->routeIs('reports.index'))
            <link href="{{ asset('css/3pl-history-premium.css') }}?v=20261207-1" rel="stylesheet">
            <script src="{{ asset('js/3pl-history.js') }}?v=20261207-1" defer></script>
        @endif
            <link href="{{ asset('css/3pl-ui-standard.css') }}?v=20261208-3" rel="stylesheet">
    @endif
    @if(auth()->user()->role === 'vm')
        <link href="{{ asset('css/vm-bootstrap-modern.css') }}?v=20261212-1" rel="stylesheet">
    @endif
    @if(request()->routeIs('vm.activities.index'))
        <link href="{{ asset('css/activity-history.css') }}?v=20261216-1" rel="stylesheet">
    @endif
    <link href="{{ asset('css/wcms-notification-polish.css') }}?v=20261208-1" rel="stylesheet">
    <title>WCMS | Wahana Complaint Management System</title>
</head>
<body @class(['wcms-app', 'wcms-app--3pl-import-preview' => request()->routeIs('3pl.handling.import.preview'), 'wcms-app--3pl-history' => auth()->user()->role === '3pl' && request()->routeIs('reports.index')]) data-live-route="{{ request()->route()?->getName() }}" data-notification-feed="{{ route('notifications.live') }}" data-vm-monitoring-url="{{ route('vm.monitoring') }}">
<a class="wcms-skip-link" href="#main-content">Lewati ke konten utama</a>
<div @class([
    'wcms-shell',
    'wcms-shell--cs' => auth()->user()->role === 'cs',
    'wcms-shell--vm' => auth()->user()->role === 'vm',
    'wcms-shell--3pl' => auth()->user()->role === '3pl',
])>
    <aside class="wcms-side" id="wcmsSidebar" aria-label="Navigasi utama">
        <div class="wcms-brand">
            <img src="{{ asset('assets/wahana-logo-transparent.png') }}" alt="Wahana Express">
        </div>
        <small>Menu {{ strtoupper(auth()->user()->role) }}</small>
        <nav class="wcms-nav mt-2">
            <a title="Dashboard" @class(['active' => request()->routeIs('dashboard')]) @if(request()->routeIs('dashboard')) aria-current="page" @endif href="{{ route('dashboard') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><rect x="3" y="3" width="7" height="9" rx="1"/><rect x="14" y="3" width="7" height="5" rx="1"/><rect x="14" y="12" width="7" height="9" rx="1"/><rect x="3" y="16" width="7" height="5" rx="1"/></svg><span>Dashboard</span></a>
            @if(in_array(auth()->user()->role, ['cs', 'vm'], true))
                <a title="{{ auth()->user()->role === 'vm' ? 'Input Tiket' : 'Input Komplain' }}" @class(['active' => request()->routeIs('complaints.create')]) @if(request()->routeIs('complaints.create')) aria-current="page" @endif href="{{ route('complaints.create') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 8v8M8 12h8"/></svg><span>{{ auth()->user()->role === 'vm' ? 'Input Tiket' : 'Input Komplain' }}</span></a>
            @elseif(auth()->user()->role === '3pl')
                <a title="Input Keluhan" @class(['active' => request()->routeIs('3pl.input')]) @if(request()->routeIs('3pl.input')) aria-current="page" @endif href="{{ route('3pl.input') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><rect x="3" y="3" width="18" height="18" rx="2"/><path d="M12 8v8M8 12h8"/></svg><span>Input Keluhan</span></a>
                <a data-task-nav="complaints" title="Keluhan Saya" @class(['active' => request()->routeIs('3pl.complaints') || (request()->routeIs('3pl.handling.show') && ($complaint->status ?? '') === 'Dalam Penanganan' && in_array($complaint->threepl_status ?? null, [null,'Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan'], true))]) href="{{ route('3pl.complaints') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M4 4h16v16H4zM4 7l8 6 8-6"/></svg><span>Keluhan Saya</span>@if(($sidebarTaskCounts['complaints'] ?? 0) > 0)<b class="wcms-nav-badge" data-task-count="complaints">{{ min(99, $sidebarTaskCounts['complaints']) }}</b>@endif</a>
            @endif
            @if(auth()->user()->role === 'vm')
                <a data-task-nav="verification" title="Daftar Keluhan" @class(['active' => request()->routeIs('vm.verification', 'complaints.list')]) @if(request()->routeIs('vm.verification', 'complaints.list')) aria-current="page" @endif href="{{ route('vm.verification') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><rect x="4" y="4" width="16" height="18" rx="2"/><path d="M9 4.5V3h6v1.5M8 10h8M8 14h8M8 18h5"/></svg><span>Daftar Keluhan</span>@if(($sidebarTaskCounts['verification'] ?? 0) > 0)<b class="wcms-nav-badge" data-task-count="verification">{{ min(99, $sidebarTaskCounts['verification']) }}</b>@endif</a>
            @endif
            @if(auth()->user()->role === 'vm')
                <a data-task-nav="monitoring" title="Monitoring Keluhan" @class(['active' => request()->routeIs('vm.monitoring')]) href="{{ route('vm.monitoring') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg><span>Monitoring Keluhan</span>@if(($sidebarTaskCounts['monitoring'] ?? 0) > 0)<b class="wcms-nav-badge" data-task-count="monitoring">{{ min(99, $sidebarTaskCounts['monitoring']) }}</b>@endif</a>
                <div class="wcms-nav-group" aria-label="Master Data 3PL">
                    <div class="wcms-nav-group-title"><i class="bi bi-truck-front" aria-hidden="true"></i><span>Master Data 3PL</span></div>
                    <a class="wcms-nav-subitem" title="Daftar 3PL" @class(['active' => request()->routeIs('vendors.index')]) href="{{ route('vendors.index') }}"><i class="bi bi-list-ul" aria-hidden="true"></i><span>Daftar 3PL</span></a>
                    <a class="wcms-nav-subitem" title="Tambah 3PL" href="{{ route('vendors.index', ['create' => 1]) }}"><i class="bi bi-plus-circle" aria-hidden="true"></i><span>Tambah 3PL</span></a>
                    <span class="wcms-nav-group-note">Edit dan aktif/nonaktif tersedia pada daftar.</span>
                </div>
                <div class="wcms-nav-group" aria-label="Manajemen User">
                    <div class="wcms-nav-group-title"><i class="bi bi-people" aria-hidden="true"></i><span>Manajemen User</span></div>
                    <a class="wcms-nav-subitem" title="Daftar akun pengguna" @class(['active' => request()->routeIs('users.index')]) href="{{ route('users.index') }}"><i class="bi bi-list-ul" aria-hidden="true"></i><span>Daftar akun</span></a>
                    <a class="wcms-nav-subitem" title="Tambah akun pengguna" href="{{ route('users.index', ['create' => 1]) }}"><i class="bi bi-person-plus" aria-hidden="true"></i><span>Tambah akun</span></a>
                    <span class="wcms-nav-group-note">Role, hak akses, edit, dan status tersedia pada daftar.</span>
                </div>
                <a title="Riwayat Keluhan" @class(['active' => request()->routeIs('reports.index')]) href="{{ route('reports.index') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5m4-1v5l3 2"/></svg><span>Riwayat Keluhan</span></a>
            @elseif(auth()->user()->role === 'cs')
                <a data-task-nav="monitoring" title="Monitoring Keluhan" @class(['active' => request()->routeIs('complaints.monitoring')]) @if(request()->routeIs('complaints.monitoring')) aria-current="page" @endif href="{{ route('complaints.monitoring') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg><span>Monitoring Keluhan</span>@if(($sidebarTaskCounts['monitoring'] ?? 0) > 0)<b class="wcms-nav-badge" data-task-count="monitoring">{{ min(99, $sidebarTaskCounts['monitoring']) }}</b>@endif</a>
            @endif
            @if(auth()->user()->role === 'cs')
                <a data-task-nav="followup" title="Tindak Lanjut Pelanggan" @class(['active' => request()->routeIs('customer-followups.index')]) @if(request()->routeIs('customer-followups.index')) aria-current="page" @endif href="{{ route('customer-followups.index') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M22 16.9v3a2 2 0 0 1-2.2 2 19.8 19.8 0 0 1-8.6-3.1 19.4 19.4 0 0 1-6-6A19.8 19.8 0 0 1 2.1 4.2 2 2 0 0 1 4.1 2h3a2 2 0 0 1 2 1.7l.5 3.2a2 2 0 0 1-.6 1.7L7.7 9.9a16 16 0 0 0 6.4 6.4l1.3-1.3a16 16 0 0 0 1.7-.6l3.2.5a2 2 0 0 1 1.7 2z"/></svg><span>Tindak Lanjut Pelanggan</span>@if(($sidebarTaskCounts['customer_followup'] ?? 0) > 0)<b class="wcms-nav-badge" data-task-count="customer_followup">{{ min(99, $sidebarTaskCounts['customer_followup']) }}</b>@endif</a>
                <a title="Riwayat Keluhan" @class(['active' => request()->routeIs('reports.index')]) @if(request()->routeIs('reports.index')) aria-current="page" @endif href="{{ route('reports.index') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5m4 1v5l3 2"/></svg><span>Riwayat Keluhan</span></a>
            @endif
            @if(false)
                <a title="Report" @class(['active' => request()->routeIs('reports.index')]) href="{{ route('reports.index') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/></svg><span>Report</span></a>
                <a title="Manajemen User" @class(['active' => request()->routeIs('users.*')]) href="{{ route('users.index') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M10 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM20 8v6M23 11h-6"/></svg><span>Manajemen User</span></a>
                <a title="Master Data 3PL" @class(['active' => request()->routeIs('vendors.index')]) href="{{ route('vendors.index') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 7h11v11H3zM14 11h4l3 3v4h-7z"/><circle cx="7.5" cy="19" r="1.5"/><circle cx="17.5" cy="19" r="1.5"/></svg><span>Master Data 3PL</span></a>
            @endif
            @if(auth()->user()->role === '3pl')
                <a data-task-nav="monitoring" title="Monitoring Keluhan" @class(['active' => request()->routeIs('3pl.monitoring') || (request()->routeIs('3pl.handling.show') && !(($complaint->status ?? '') === 'Dalam Penanganan' && in_array($complaint->threepl_status ?? null, [null,'Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan'], true)))]) @if(request()->routeIs('3pl.monitoring')) aria-current="page" @endif href="{{ route('3pl.monitoring') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 12h4l3-8 4 16 3-8h4"/></svg><span>Monitoring Keluhan</span>@if(($sidebarTaskCounts['monitoring'] ?? 0) > 0)<b class="wcms-nav-badge" data-task-count="monitoring">{{ min(99, $sidebarTaskCounts['monitoring']) }}</b>@endif</a>
                <a data-task-nav="history" title="Riwayat Keluhan" @class(['active' => request()->routeIs('reports.index')]) href="{{ route('reports.index') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path d="M3 12a9 9 0 1 0 2.6-6.4L3 8"/><path d="M3 3v5h5m4-1v5l3 2"/></svg><span>Riwayat Keluhan</span>@if(($sidebarTaskCounts['history'] ?? 0) > 0)<b class="wcms-nav-badge" data-task-count="history">{{ min(99, $sidebarTaskCounts['history']) }}</b>@endif</a>
                <a title="Profil 3PL" @class(['active' => request()->routeIs('profile.*')]) href="{{ route('profile.edit') }}"><svg class="lucide-icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M20 21a8 8 0 0 0-16 0"/></svg><span>Profil 3PL</span></a>
            @endif
        </nav>
        @php
            $profileNameParts = array_values(array_filter(preg_split('/\s+/', trim(auth()->user()->name)) ?: []));
            $profileInitials = collect(array_slice($profileNameParts, 0, 2))
                ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                ->implode('');
        @endphp
        <a class="wcms-profile-card" href="{{ route('profile.edit') }}" aria-label="Ubah profil akun {{ auth()->user()->name }}" title="Ubah profil">
            @if(auth()->user()->avatar_path)
                <img class="wcms-profile-avatar" src="{{ asset('storage/'.auth()->user()->avatar_path) }}" alt="">
            @else
                <span class="wcms-profile-avatar" aria-hidden="true">{{ $profileInitials ?: 'U' }}</span>
            @endif
            <span class="wcms-profile-details">
                <span class="wcms-profile-caption">Akun aktif</span>
                <strong>{{ auth()->user()->name }}</strong>
                <span class="wcms-profile-role"><i class="bi bi-shield-check" aria-hidden="true"></i>{{ strtoupper(auth()->user()->role) }}</span>
            </span>
            <span class="wcms-profile-status" aria-hidden="true"><i></i></span>
        </a>
        @if(in_array(auth()->user()->role, ['cs', 'vm', '3pl'], true))
            <div class="wcms-sidebar-footer" aria-label="Informasi aplikasi">
                <i class="bi bi-shield-check" aria-hidden="true"></i>
                <span>WCMS <b>•</b> Wahana Express</span>
            </div>
        @endif
    </aside>
    <section class="wcms-main">
        <header class="wcms-top">
            <div class="wcms-top-context">
                <button class="wcms-sidebar-toggle" type="button" data-sidebar-toggle aria-label="Perkecil navigasi" title="Perkecil navigasi" aria-expanded="true" aria-controls="wcmsSidebar"><span class="wcms-menu-icon" aria-hidden="true"><span></span><span></span><span></span></span></button>
                @include('partials.topbar-title')
            </div>
            <div @class(['d-flex align-items-center gap-3', 'wcms-top-actions', 'wcms-top-actions--vm' => auth()->user()->role === 'vm'])>
                @php
                    $notificationUser = auth()->user();
                    $unreadNotificationCount = $notificationUser->unreadNotifications()->count();
                    $recentNotifications = $notificationUser->notifications()->latest()->limit(5)->get();
                @endphp
                <div class="dropdown wcms-notification-menu">
                    <button class="wcms-notification-link wcms-notification-trigger" type="button" id="notificationMenuButton" data-notification-button data-bs-toggle="dropdown" aria-expanded="false" aria-label="Notifikasi{{ $unreadNotificationCount ? ', '.$unreadNotificationCount.' belum dibaca' : '' }}" title="Notifikasi">
                        <svg class="wcms-notification-icon" viewBox="0 0 24 24" aria-hidden="true"><path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
                        @if($unreadNotificationCount > 0)<span class="wcms-notification-badge" data-notification-badge>{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>@endif
                    </button>
                    <div class="dropdown-menu dropdown-menu-end wcms-notification-dropdown" aria-labelledby="notificationMenuButton">
                        <div class="wcms-notification-dropdown-heading">
                            <div><strong>Notifikasi</strong><span data-notification-unread-label @if(!$unreadNotificationCount) hidden @endif>{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }} belum dibaca</span></div>
                            <div class="wcms-notification-dropdown-actions">
                                @if($unreadNotificationCount > 0)<form method="post" action="{{ route('notifications.read-all') }}" data-notification-read-all>@csrf<button type="submit" title="Tandai semua dibaca"><i class="bi bi-check2-all" aria-hidden="true"></i><span>Tandai semua dibaca</span></button></form>@endif
                                @if($recentNotifications->isNotEmpty())<form method="post" action="{{ route('notifications.destroy-all') }}" data-notification-delete-all data-wcms-confirm="Semua notifikasi pada akun Anda akan dihapus dan tidak dapat dikembalikan." data-wcms-confirm-title="Hapus semua notifikasi" data-wcms-confirm-submit="Ya, Hapus Semua">@csrf @method('DELETE')<button type="submit" title="Hapus semua notifikasi"><i class="bi bi-trash3" aria-hidden="true"></i><span>Hapus semua</span></button></form>@endif
                            </div>
                        </div>
                        <div class="wcms-notification-feed-list" data-notification-feed-list>
                        @forelse($recentNotifications as $notification)
                            @php $notificationIcon = match($notification->data['event'] ?? '') { 'customer_followup_requested', 'customer_followup_assigned_to_cs' => 'bi-person-lines-fill', 'threepl_handling_update', 'vm_push_3pl' => 'bi-truck', 'complaint_report_submitted' => 'bi-chat-left-text-fill', default => ($notification->read_at ? 'bi-bell' : 'bi-bell-fill') }; @endphp
                            <div class="wcms-notification-preview{{ $notification->read_at ? '' : ' is-unread' }}" data-notification-id="{{ $notification->id }}">
                              <a class="dropdown-item wcms-notification-preview-link" href="{{ route('notifications.open', $notification->id) }}">
                                <span class="wcms-notification-preview-icon" aria-hidden="true"><i class="bi {{ $notificationIcon }}"></i></span>
                                <span class="wcms-notification-preview-content">
                                    <strong>{{ $notification->data['title'] ?? 'Pembaruan tiket' }}</strong>
                                    <span>{{ $notification->data['message'] ?? 'Terdapat pembaruan pada sistem WCMS.' }}</span>
                                    <time datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->translatedFormat('d M Y, H:i') }}</time>
                                </span>
                                @if(!$notification->read_at)<span class="wcms-notification-preview-dot" aria-label="Belum dibaca"></span>@endif
                              </a>
                              <form method="post" action="{{ route('notifications.destroy', $notification->id) }}" class="wcms-notification-delete-form" data-notification-delete>@csrf @method('DELETE')<button type="submit" title="Hapus notifikasi" aria-label="Hapus notifikasi"><i class="bi bi-trash3" aria-hidden="true"></i></button></form>
                            </div>
                        @empty
                            <p class="wcms-notification-dropdown-empty"><strong>Tidak ada notifikasi</strong><span>Notifikasi terbaru akan muncul di sini.</span></p>
                        @endforelse
                        </div>
                        <a class="wcms-notification-dropdown-footer" href="{{ route('notifications.index') }}">Lihat semua notifikasi <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
                    </div>
                </div>
                <form method="post" action="{{ route('logout') }}" class="wcms-quick-logout" data-wcms-quick-logout>
                    @csrf
                    <button type="submit" class="wcms-notification-link" title="Keluar" aria-label="Keluar dari akun"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></button>
                </form>
                @include('partials.account-menu', ['profileInitials' => $profileInitials])
            </div>
        </header>
        <main class="wcms-content" id="main-content">
            @if(session('ok'))<div class="toast-wrap" data-success-toast role="status" aria-live="polite"><div class="alert alert-success shadow-sm"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span>{{ session('ok') }}</span><button type="button" data-dismiss-success-toast aria-label="Tutup notifikasi"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div></div>@endif
            @if(session('error'))<div class="toast-wrap" data-error-toast role="alert" aria-live="assertive"><div class="alert alert-danger shadow-sm"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><span>{{ session('error') }}</span><button type="button" data-dismiss-error-toast aria-label="Tutup notifikasi"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div></div>@endif
            @yield('content')
        </main>
        <footer class="wcms-app-footer">
            <span>WCMS</span>
            <span aria-hidden="true">•</span>
            <span>Wahana Express</span>
        </footer>
    </section>
</div>
<button class="wcms-sidebar-backdrop" type="button" data-sidebar-backdrop aria-label="Tutup navigasi"></button>
<div class="wcms-live-notice" data-live-notice role="status" aria-live="polite" hidden><i class="bi bi-bell-fill" aria-hidden="true"></i><span><strong data-live-notice-title></strong><small data-live-notice-message></small></span><button type="button" data-dismiss-live-notice aria-label="Tutup notifikasi"><i class="bi bi-x-lg" aria-hidden="true"></i></button></div>
<div class="wcms-toast-region" data-wcms-toast-region aria-live="polite" aria-atomic="true"></div>
<dialog class="wcms-confirm-dialog" data-wcms-confirm-dialog aria-labelledby="wcms-confirm-title" aria-describedby="wcms-confirm-message">
    <form method="dialog" class="wcms-confirm-card">
        <span class="wcms-confirm-icon" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
        <h2 id="wcms-confirm-title">Konfirmasi</h2>
        <p id="wcms-confirm-message"></p>
        <div class="wcms-confirm-actions"><button type="submit" value="cancel" class="btn btn-outline-secondary" data-wcms-confirm-cancel>Batal</button><button type="submit" value="confirm" class="btn btn-primary" data-wcms-confirm-accept>Ya, Lanjutkan</button></div>
    </form>
</dialog>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
(() => {
    const confirmDialog = document.querySelector('[data-wcms-confirm-dialog]');
    const confirmMessage = confirmDialog?.querySelector('#wcms-confirm-message');
    const confirmTitle = confirmDialog?.querySelector('#wcms-confirm-title');
    const confirmAccept = confirmDialog?.querySelector('[data-wcms-confirm-accept]');
    const toastRegion = document.querySelector('[data-wcms-toast-region]');
    let confirmResolver = null;
    const askForConfirmation = (form) => new Promise((resolve) => {
        if (!confirmDialog || confirmDialog.open || confirmResolver) { resolve(false); return; }
        confirmResolver = resolve;
        confirmTitle.textContent = form.dataset.wcmsConfirmTitle || 'Konfirmasi';
        confirmMessage.textContent = form.dataset.wcmsConfirm || 'Lanjutkan proses ini?';
        confirmAccept.textContent = form.dataset.wcmsConfirmSubmit || 'Ya, Lanjutkan';
        confirmDialog.returnValue = 'cancel';
        confirmDialog.showModal();
    });
    confirmDialog?.addEventListener('close', () => {
        const resolve = confirmResolver;
        confirmResolver = null;
        resolve?.(confirmDialog.returnValue === 'confirm');
    });
    window.wcmsNotify = (type, message, title) => {
        if (!toastRegion) return;
        const kind = ['success', 'error', 'info'].includes(type) ? type : 'info';
        const toast = document.createElement('div');
        toast.className = `wcms-toast wcms-toast--${kind}`;
        toast.setAttribute('role', kind === 'error' ? 'alert' : 'status');
        const icon = document.createElement('i');
        icon.className = `bi ${kind === 'success' ? 'bi-check-circle-fill' : kind === 'error' ? 'bi-exclamation-circle-fill' : 'bi-info-circle-fill'}`;
        icon.setAttribute('aria-hidden', 'true');
        const copy = document.createElement('span');
        const heading = document.createElement('strong'); heading.textContent = title || (kind === 'success' ? 'Berhasil' : kind === 'error' ? 'Terjadi kesalahan' : 'Informasi');
        const body = document.createElement('small'); body.textContent = String(message || '');
        copy.append(heading, body);
        const close = document.createElement('button'); close.type = 'button'; close.setAttribute('aria-label', 'Tutup notifikasi'); close.innerHTML = '<i class="bi bi-x-lg" aria-hidden="true"></i>';
        const dismiss = () => { toast.classList.add('is-hiding'); window.setTimeout(() => toast.remove(), 220); };
        close.addEventListener('click', dismiss);
        toast.append(icon, copy, close); toastRegion.append(toast);
        window.setTimeout(dismiss, 5200);
    };
    document.addEventListener('submit', async (event) => {
        const form = event.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-wcms-confirm')) return;
        if (event.defaultPrevented || form.dataset.wcmsConfirmed === '1') { delete form.dataset.wcmsConfirmed; return; }
        event.preventDefault();
        if (form.dataset.wcmsConfirmPending === '1') return;
        form.dataset.wcmsConfirmPending = '1';
        const submitter = event.submitter;
        const accepted = await askForConfirmation(form);
        delete form.dataset.wcmsConfirmPending;
        if (!accepted || !form.isConnected) return;
        form.dataset.wcmsConfirmed = '1';
        if (typeof form.requestSubmit === 'function') form.requestSubmit(submitter instanceof HTMLElement && submitter.form === form ? submitter : undefined);
        else form.submit();
    });
    const successToast = document.querySelector('[data-success-toast]');
    if (successToast) {
        const dismiss = () => { successToast.classList.add('is-hiding'); window.setTimeout(() => successToast.remove(), 250); };
        successToast.querySelector('[data-dismiss-success-toast]')?.addEventListener('click', dismiss);
        window.setTimeout(dismiss, 4500);
    }
    const errorToast = document.querySelector('[data-error-toast]');
    if (errorToast) {
        const dismiss = () => { errorToast.classList.add('is-hiding'); window.setTimeout(() => errorToast.remove(), 250); };
        errorToast.querySelector('[data-dismiss-error-toast]')?.addEventListener('click', dismiss);
        window.setTimeout(dismiss, 6000);
    }
    const page = document.body;
    const iconProbe = document.querySelector('.wcms-content .bi, .wcms-side .bi');
    if (iconProbe) {
        const iconStyles = getComputedStyle(iconProbe, '::before');
        if (iconStyles.content === 'none' || !iconStyles.fontFamily.toLowerCase().includes('bootstrap-icons')) {
            page.classList.add('wcms-icons-fallback');
        }
    }
    const shell = document.querySelector('.wcms-shell');
    const sidebarToggle = document.querySelector('.wcms-top [data-sidebar-toggle]');
    const backdrop = document.querySelector('[data-sidebar-backdrop]');
    const mobileNav = window.matchMedia('(max-width: 767.98px)');
    const collapsedKey = 'wcms-sidebar-collapsed';
    const setSidebarState = (collapsed, mobileOpen = false) => {
        shell?.classList.toggle('wcms-sidebar-collapsed', collapsed && !mobileNav.matches);
        shell?.classList.toggle('wcms-sidebar-open', mobileOpen && mobileNav.matches);
        document.body.classList.toggle('wcms-sidebar-drawer-open', mobileOpen && mobileNav.matches);
        if (sidebarToggle) {
            const expanded = mobileNav.matches ? mobileOpen : !collapsed;
            sidebarToggle.setAttribute('aria-expanded', String(expanded));
            const label = mobileNav.matches ? (expanded ? 'Tutup navigasi' : 'Buka navigasi') : (expanded ? 'Perkecil navigasi' : 'Perluas navigasi');
            sidebarToggle.setAttribute('aria-label', label);
            sidebarToggle.title = label;
        }
    };
    let initiallyCollapsed = false;
    try { initiallyCollapsed = localStorage.getItem(collapsedKey) === 'true'; } catch (_) { /* Use the expanded sidebar when browser storage is unavailable. */ }
    setSidebarState(initiallyCollapsed);
    sidebarToggle?.addEventListener('click', () => {
        if (mobileNav.matches) {
            setSidebarState(initiallyCollapsed, !shell?.classList.contains('wcms-sidebar-open'));
        } else {
            const collapsed = !shell?.classList.contains('wcms-sidebar-collapsed');
            initiallyCollapsed = collapsed;
            try { localStorage.setItem(collapsedKey, String(collapsed)); } catch (_) { /* Sidebar remains usable for this page view. */ }
            setSidebarState(collapsed);
        }
    });
    backdrop?.addEventListener('click', () => setSidebarState(initiallyCollapsed, false));
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape' && shell?.classList.contains('wcms-sidebar-open')) {
            setSidebarState(initiallyCollapsed, false);
            sidebarToggle?.focus();
        }
    });
    mobileNav.addEventListener?.('change', () => setSidebarState(initiallyCollapsed));

    const notificationFeed = page.dataset.notificationFeed;
    const liveRoute = page.dataset.liveRoute;
    const notificationButton = document.querySelector('[data-notification-button]');
    const notificationList = document.querySelector('[data-notification-feed-list]');
    const notificationDropdown = notificationButton?.parentElement?.querySelector('.wcms-notification-dropdown');
    if (notificationButton && notificationDropdown && !window.bootstrap?.Dropdown) {
        notificationButton.removeAttribute('data-bs-toggle');
        const setNotificationDropdownOpen = (open) => {
            notificationDropdown.classList.toggle('show', open);
            notificationButton.setAttribute('aria-expanded', String(open));
        };
        notificationButton.addEventListener('click', (event) => {
            event.stopPropagation();
            setNotificationDropdownOpen(!notificationDropdown.classList.contains('show'));
        });
        document.addEventListener('click', (event) => {
            if (!notificationDropdown.contains(event.target) && !notificationButton.contains(event.target)) {
                setNotificationDropdownOpen(false);
            }
        });
        document.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') setNotificationDropdownOpen(false);
        });
    }
    const unreadLabel = document.querySelector('[data-notification-unread-label]');
    const liveNotice = document.querySelector('[data-live-notice]');
    const knownNotificationIds = new Set(Array.from(notificationList?.querySelectorAll('[data-notification-id]') || []).map((item) => item.dataset.notificationId));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const updateNotificationCount = (count) => {
        const normalized = Number(count || 0);
        let badge = document.querySelector('[data-notification-badge]');
        if (normalized > 0 && !badge && notificationButton) {
            badge = document.createElement('span');
            badge.className = 'wcms-notification-badge';
            badge.dataset.notificationBadge = '';
            notificationButton.append(badge);
        }
        if (badge) { badge.textContent = formatCount(normalized); badge.hidden = normalized === 0; }
        if (notificationButton) {
            notificationButton.setAttribute('aria-label', `Notifikasi${normalized ? `, ${formatCount(normalized)} belum dibaca` : ''}`);
        }
        if (unreadLabel) { unreadLabel.textContent = `${formatCount(normalized)} belum dibaca`; unreadLabel.hidden = normalized === 0; }
    };
    let notificationRequestRunning = false;
    let statusRequestRunning = false;
    let reviewRequestRunning = false;

    const formatCount = (count) => count > 99 ? '99+' : String(count);
    const refreshNotifications = async () => {
        if (notificationRequestRunning || document.hidden || !notificationFeed) return;
        notificationRequestRunning = true;
        try {
            const response = await fetch(notificationFeed, {headers: {'Accept': 'application/json'}, cache: 'no-store', credentials: 'same-origin'});
            if (!response.ok) return;
            const data = await response.json();
            const taskCounts = data.task_counts || {};
            document.querySelectorAll('[data-task-nav]').forEach((link) => {
                const key = link.dataset.taskNav;
                // Riwayat 3PL is informational only; it must never receive a task badge.
                if (key === 'history' && document.querySelector('.wcms-shell--3pl')) return;
                let badge = link.querySelector('[data-task-count]');
                if (!badge) {
                    badge = document.createElement('b');
                    badge.className = 'wcms-nav-badge';
                    badge.dataset.taskCount = key;
                    link.append(badge);
                }
            });
            document.querySelectorAll('[data-task-count]').forEach((badge) => {
                const count = Number(taskCounts[badge.dataset.taskCount] || 0);
                badge.textContent = formatCount(count);
                badge.hidden = count === 0;
            });
            document.querySelectorAll('.wcms-nav a').forEach((link) => {
                const badge = link.querySelector('[data-task-count]');
                if (badge) link.setAttribute('aria-label', `${link.title}, ${Number(taskCounts[badge.dataset.taskCount] || 0)} tugas`);
            });
            const incoming = Array.isArray(data.notifications) ? data.notifications : [];
            const newestNotification = incoming.find((item) => !knownNotificationIds.has(String(item.id)));
            incoming.forEach((item) => knownNotificationIds.add(String(item.id)));
            if (newestNotification && liveNotice) {
                const title = liveNotice.querySelector('[data-live-notice-title]');
                const message = liveNotice.querySelector('[data-live-notice-message]');
                if (title) title.textContent = newestNotification.title || 'Pembaruan tiket';
                if (message) message.textContent = newestNotification.message || '';
                liveNotice.hidden = false;
                window.clearTimeout(liveNotice.dismissTimer);
                liveNotice.dismissTimer = window.setTimeout(() => { liveNotice.hidden = true; }, 7000);
            }
            const count = Number(data.unread_count || 0);
            updateNotificationCount(count);
            if (notificationList) {
                notificationList.replaceChildren();
                if (!incoming.length) {
                    const empty = document.createElement('p');
                    empty.className = 'wcms-notification-dropdown-empty';
                    const emptyTitle = document.createElement('strong');
                    emptyTitle.textContent = 'Tidak ada notifikasi';
                    const emptyDescription = document.createElement('span');
                    emptyDescription.textContent = 'Notifikasi terbaru akan muncul di sini.';
                    empty.append(emptyTitle, emptyDescription);
                    notificationList.append(empty);
                } else {
                    incoming.forEach((item) => {
                        const row = document.createElement('div');
                        row.className = `wcms-notification-preview${item.read_at ? '' : ' is-unread'}`;
                        row.dataset.notificationId = item.id;
                        const link = document.createElement('a');
                        link.className = 'dropdown-item wcms-notification-preview-link';
                        link.href = item.url;
                        const iconWrap = document.createElement('span');
                        iconWrap.className = 'wcms-notification-preview-icon';
                        iconWrap.setAttribute('aria-hidden', 'true');
                        const icon = document.createElement('i');
                        icon.className = `bi ${item.icon || (item.read_at ? 'bi-bell' : 'bi-bell-fill')}`;
                        iconWrap.append(icon);
                        const content = document.createElement('span');
                        content.className = 'wcms-notification-preview-content';
                        const title = document.createElement('strong'); title.textContent = item.title || 'Pembaruan tiket';
                        const message = document.createElement('span'); message.textContent = item.message || '';
                        const time = document.createElement('time'); time.dateTime = item.created_at || ''; time.textContent = item.created_label || '';
                        content.append(title, message, time);
                        link.append(iconWrap, content);
                        if (!item.read_at) { const dot = document.createElement('span'); dot.className = 'wcms-notification-preview-dot'; dot.setAttribute('aria-label', 'Belum dibaca'); link.append(dot); }
                        const form = document.createElement('form');
                        form.method = 'post'; form.action = item.delete_url; form.className = 'wcms-notification-delete-form'; form.dataset.notificationDelete = '';
                        const token = document.createElement('input'); token.type = 'hidden'; token.name = '_token'; token.value = csrfToken;
                        const method = document.createElement('input'); method.type = 'hidden'; method.name = '_method'; method.value = 'DELETE';
                        const deleteButton = document.createElement('button'); deleteButton.type = 'submit'; deleteButton.title = 'Hapus notifikasi'; deleteButton.setAttribute('aria-label', 'Hapus notifikasi'); deleteButton.innerHTML = '<i class="bi bi-trash3" aria-hidden="true"></i>';
                        form.append(token, method, deleteButton); row.append(link, form); notificationList.append(row);
                    });
                }
            }
        } catch (_) {
            // Keep the current notification display if the connection is temporarily unavailable.
        } finally { notificationRequestRunning = false; }
    };

    document.addEventListener('submit', async (event) => {
        const form = event.target instanceof HTMLFormElement ? event.target.closest('[data-notification-delete]') : null;
        if (!form || form.dataset.deleting === '1') return;
        event.preventDefault();
        form.dataset.deleting = '1';
        const button = form.querySelector('button');
        if (button) button.disabled = true;
        try {
            const response = await fetch(form.action, {method: 'DELETE', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrfToken, 'X-Requested-With': 'XMLHttpRequest'}, credentials: 'same-origin'});
            if (!response.ok) throw new Error('delete_failed');
            const data = await response.json();
            form.closest('[data-notification-id]')?.remove();
            updateNotificationCount(data.unread_count || 0);
            if (notificationList && !notificationList.querySelector('[data-notification-id]')) {
                const empty = document.createElement('p');
                empty.className = 'wcms-notification-dropdown-empty';
                const emptyTitle = document.createElement('strong');
                emptyTitle.textContent = 'Tidak ada notifikasi';
                const emptyDescription = document.createElement('span');
                emptyDescription.textContent = 'Notifikasi terbaru akan muncul di sini.';
                empty.append(emptyTitle, emptyDescription);
                notificationList.replaceChildren(empty);
                document.querySelector('[data-notification-delete-all]')?.remove();
            }
            if (Number(data.unread_count || 0) === 0) document.querySelector('[data-notification-read-all]')?.remove();
            window.wcmsNotify?.('success', 'Notifikasi berhasil dihapus.');
        } catch (_) {
            if (button) button.disabled = false;
            window.wcmsNotify?.('error', 'Notifikasi tidak dapat dihapus.');
        } finally { delete form.dataset.deleting; }
    });

    const refreshComplaintStatus = async () => {
        const liveRoutes = ['vm.monitoring', 'vm.verification', 'complaints.list', 'complaints.monitoring', 'complaints.followup.index', '3pl.complaints', '3pl.monitoring', '3pl.handling.show', '3pl.evidence.index'];
        if (statusRequestRunning || document.hidden || !liveRoutes.includes(liveRoute)) return;
        if (document.activeElement?.closest('.vm-monitoring-filterbar, .monitoring-filter')) return;
        statusRequestRunning = true;
        try {
            const response = await fetch(window.location.href, {headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store', credentials: 'same-origin'});
            if (response.status === 404 && liveRoute === 'vm.complaints.review') { window.location.assign(page.dataset.vmMonitoringUrl); return; }
            if (!response.ok) return;
            const html = await response.text();
            const nextDocument = new DOMParser().parseFromString(html, 'text/html');
            const selectors = liveRoute === 'vm.monitoring'
                ? ['.vm-monitoring-kpis', '.vm-monitoring-list']
                : ['.cs-ticket-summary', '.monitoring-summary', '.monitoring-table-caption', '.vm-ticket-list-table-wrap', '.monitoring-table-wrap', '.table-responsive', '.pagination'];
            selectors.forEach((selector) => {
                const currentNodes = document.querySelectorAll(`.wcms-content ${selector}`);
                const nextNodes = nextDocument.querySelectorAll(`.wcms-content ${selector}`);
                currentNodes.forEach((currentNode, index) => {
                    const nextNode = nextNodes[index];
                    if (nextNode && currentNode.isConnected) currentNode.replaceWith(nextNode.cloneNode(true));
                });
            });
        } catch (_) {
            // Leave the rendered ticket list intact and retry on the next poll.
        } finally { statusRequestRunning = false; }
    };

    const refreshOpenReviewTicket = async () => {
        if (reviewRequestRunning || document.hidden || !['vm.complaints.review', 'complaints.show'].includes(liveRoute)) return;
        reviewRequestRunning = true;
        try {
            const response = await fetch(window.location.href, {headers: {'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest'}, cache: 'no-store', credentials: 'same-origin'});
            if (!response.ok) return;
            const html = await response.text();
            const nextDocument = new DOMParser().parseFromString(html, 'text/html');
            const currentStatus = document.querySelector('[data-complaint-current-status, .review-ticket-summary--bar > div:nth-child(5) strong]')?.textContent.trim();
            const nextStatus = nextDocument.querySelector('[data-complaint-current-status, .review-ticket-summary--bar > div:nth-child(5) strong]')?.textContent.trim();
            if (currentStatus && nextStatus && currentStatus !== nextStatus) window.location.reload();
        } catch (_) {
            // Retry on the next poll if the review page cannot be refreshed.
        } finally { reviewRequestRunning = false; }
    };

    const refreshReviewSla = () => {
        document.querySelectorAll('[data-sla-deadline]').forEach((label) => {
            const deadline = Date.parse(label.dataset.slaDeadline);
            if (!Number.isFinite(deadline)) return;
            const seconds = Math.floor((deadline - Date.now()) / 1000);
            const hours = Math.ceil(Math.abs(seconds) / 3600);
            label.classList.toggle('is-late', seconds < 0);
            label.classList.toggle('is-soon', seconds >= 0 && seconds <= 86400);
            label.textContent = seconds < 0 ? `Overdue · ${Math.max(1, hours)} jam` : `Sisa ${Math.max(1, hours)} jam`;
        });
    };

    refreshNotifications();
    refreshComplaintStatus();
    refreshOpenReviewTicket();
    refreshReviewSla();
    window.setInterval(refreshNotifications, 10000);
    window.setInterval(refreshComplaintStatus, 30000);
    window.setInterval(refreshOpenReviewTicket, 5000);
    window.setInterval(refreshReviewSla, 1000);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) { refreshNotifications(); refreshComplaintStatus(); refreshOpenReviewTicket(); } });
    document.querySelector('[data-dismiss-live-notice]')?.addEventListener('click', () => { if (liveNotice) liveNotice.hidden = true; });
})();
</script>
<script>
document.querySelectorAll('.wcms-nav a[title="Tindak Lanjut Pelanggan"]').forEach((link) => { link.title = 'Follow Up Customer'; link.classList.add('wcms-followup-customer-link'); });
</script>
@stack('scripts')
@if($errors->any())<script type="application/json" id="wcms-field-errors">{!! json_encode($errors->messages(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>@endif
<script src="{{ asset('js/wcms-interface.js') }}" defer></script>
@if(auth()->user()->role === 'cs')
    <script src="{{ asset('js/cs-icons.js') }}?v=20261207-1" defer></script>
@endif
</body>
</html>

