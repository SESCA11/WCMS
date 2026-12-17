@php
    $topbarRole = match(auth()->user()->role) { 'cs'=>'Customer Service', 'vm'=>'Vendor Management', default=>'Mitra 3PL' };
    $topbarTitle = match(true) {
        request()->routeIs('dashboard') => 'Dashboard',
        request()->routeIs('profile.*') => 'Profil Saya',
        request()->routeIs('notifications.*') => 'Notifikasi',
        request()->routeIs('users.*') => 'Manajemen User',
        request()->routeIs('vendors.*') => 'Master Data 3PL',
        request()->routeIs('sla.*') => 'Konfigurasi SLA',
        request()->routeIs('complaints.create') => auth()->user()->role==='vm' ? 'Input Tiket' : 'Input Komplain',
        request()->routeIs('complaints.edit') => 'Edit Data Tiket',
        request()->routeIs('complaints.list') => 'Daftar Keluhan',
        request()->routeIs('vm.verification') => 'Daftar Keluhan',
        request()->routeIs('vm.complaints.review') => 'Review Tiket',
        request()->routeIs('vm.activities.*') => 'Pembaruan Penanganan',
        request()->routeIs('complaints.followup.*') => 'Follow Up Customer',
        request()->routeIs('3pl.input') => 'Input Keluhan',
        request()->routeIs('3pl.complaints') => 'Keluhan Saya',
        request()->routeIs('3pl.monitoring') => 'Monitoring Keluhan',
        request()->routeIs('3pl.evidence.*') => 'Bukti & Lampiran',
        request()->routeIs('vm.monitoring','complaints.monitoring') => 'Monitoring Keluhan',
        request()->routeIs('customer-followups.index') => 'Follow Up Customer',
        request()->routeIs('reports.*') => 'Riwayat Keluhan',
        request()->routeIs('complaints.import*','3pl.handling.import*') => 'Preview Import',
        request()->routeIs('3pl.handling.*','complaints.show') => 'Detail Complaint',
        default => 'Operasional Complaint',
    };
@endphp
<div class="wcms-top-label"><span class="eyebrow">WCMS / {{ $topbarRole }}</span><div class="wcms-header-page-title">{{ $topbarTitle }}</div></div>
