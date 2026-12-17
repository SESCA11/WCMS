@extends('layout')
@section('content')
@if($isCsDashboard)
    @include('dashboard-cs')
@elseif($isVmDashboard ?? false)
    @include('dashboard-vm')
@elseif($is3plDashboard ?? false)
    @include('dashboard-3pl')
@else
<div class="d-flex justify-content-between align-items-end mb-4">
    <div>
        <div class="eyebrow">Overview {{ strtoupper(auth()->user()->role) }}</div>
        <h1 class="page-title">Dashboard</h1>
        <p class="text-secondary mb-0">
            @if(auth()->user()->role === '3pl') Complaint yang ditugaskan kepada {{ auth()->user()->vendor?->name ?: 'vendor Anda' }}.
            @elseif(auth()->user()->role === 'cs') Complaint yang Anda input dan tindak lanjuti.
            @else Pantau seluruh aktivitas complaint dan vendor 3PL.
            @endif
        </p>
    </div>
    @if(in_array(auth()->user()->role, ['cs','vm']))
        <a class="btn btn-wahana px-4" href="{{ route('complaints.create') }}"><i class="bi bi-plus-lg me-2"></i>Buat Tiket</a>
    @endif
    @include('profile.dashboard-card')
</div>

<div class="row g-3 mb-4">
    <div class="col-md-3"><div class="stat-card"><div class="stat-label">Total Complaint</div><div class="stat-number">{{ $stats['total'] }}</div><small class="text-primary">Sesuai akses akun</small></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-label">{{ auth()->user()->role==='3pl' ? 'Perlu Ditangani' : 'Menunggu Verifikasi' }}</div><div class="stat-number">{{ $stats['verification'] }}</div><small class="text-warning">{{ auth()->user()->role==='3pl' ? 'Tugas aktif' : 'Menunggu tindakan VM' }}</small></div></div>
    <div class="col-md-3"><div class="stat-card"><div class="stat-label">{{ auth()->user()->role==='3pl' ? 'Sedang Diproses' : 'Sedang Ditangani' }}</div><div class="stat-number">{{ $stats['handling'] }}</div><small class="text-primary">Dalam proses</small></div></div>
    @if(auth()->user()->role==='3pl')<div class="col-md-3"><div class="stat-card"><div class="stat-label">Menunggu Review VM</div><div class="stat-number">{{ $stats['review'] }}</div><small class="text-primary">Hasil sudah dikirim</small></div></div>@endif
    <div class="col-md-3"><div class="stat-card"><div class="stat-label">{{ auth()->user()->role==='3pl' ? 'Perlu Revisi' : 'Selesai' }}</div><div class="stat-number">{{ auth()->user()->role==='3pl' ? $stats['revision'] : $stats['closed'] }}</div><small class="text-success">{{ auth()->user()->role==='3pl' ? 'Dikembalikan VM' : 'Case closed' }}</small></div></div>
</div>

<div class="panel p-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div><h5 class="section-title mb-1">Daftar Complaint</h5><span class="text-secondary small">Hanya complaint yang dapat diakses akun ini</span></div>
        @if(in_array(auth()->user()->role, ['vm','3pl']))<a href="{{ route('reports.index') }}" class="btn btn-sm btn-outline-primary">Lihat Laporan</a>@endif
    </div>
    <div class="table-responsive"><table class="table align-middle">
        <thead><tr><th>No Tiket</th><th>No Resi Wahana</th><th>Jenis Complaint</th>@if(auth()->user()->role === 'vm')<th>Vendor 3PL</th>@endif<th>Status</th><th>SLA</th><th>Aksi</th></tr></thead>
        <tbody>@forelse($complaints as $complaint)<tr>
            <td class="fw-semibold">{{ $complaint->ticket_no }}</td>
            <td>{{ $complaint->waybill_no ?: '-' }}</td>
            <td>{{ $complaint->category }}</td>
            @if(auth()->user()->role === 'vm')<td>{{ $complaint->vendor?->name ?: 'Belum dipilih' }}</td>@endif
            <td><span class="badge-status wcms-status--{{ \App\Models\Complaint::statusTone($complaint->simpleStatusForRole()) }}">{{ $complaint->simpleStatusForRole() }}</span></td>
            <td>{{ $complaint->sla_deadline?->format('d M Y, H:i') ?? '-' }}</td>
            <td><a class="btn btn-sm btn-light" href="{{ route('complaints.show',$complaint) }}">{{ auth()->user()->role==='3pl' ? 'Detail / Update' : 'Detail' }} <i class="bi bi-arrow-right"></i></a></td>
        </tr>@empty<tr><td colspan="{{ auth()->user()->role === 'vm' ? 7 : 6 }}" class="text-center py-5 text-secondary">Belum ada complaint untuk akun ini.</td></tr>@endforelse</tbody>
    </table></div>
    {{ $complaints->links() }}
</div>
@endif
@endsection
