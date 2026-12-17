@extends('layout')

@section('content')
@php
    $statusLabels = [
        'Diajukan untuk Review VM' => 'Menunggu Review',
        'Revisi Penanganan' => 'Perlu Revisi',
        'Siap Assignment' => 'Menunggu Penanganan',
    ];
    $statusTones = [
        'Dalam Penanganan' => 'working',
        'Diajukan untuk Review VM' => 'review',
        'Perlu Revisi' => 'revision',
        'Revisi Penanganan' => 'revision',
        'Siap Assignment' => 'waiting',
        'Menunggu Follow-up Customer' => 'followup',
        'Siap Ditutup' => 'review',
        'Rejected' => 'closed',
    ];
    $hasFilters = collect($filters)->except('per_page')->contains(fn ($value) => filled($value));
    $perPage = $perPage ?? 10;
    $isMonitoring = $isMonitoring ?? false;
@endphp
<section @class(['pl-complaint-page wcms-vendor-workspace', 'pl-complaint-page--monitoring' => $isMonitoring])>
    <header class="pl-complaint-heading">
        <div class="pl-complaint-heading-main">
            <x-ui.page-heading eyebrow="RUANG KERJA MITRA" :title="$isMonitoring ? 'Monitoring Keluhan' : 'Keluhan Saya'" :description="$isMonitoring ? 'Pantau perkembangan keluhan, hasil penanganan, dan update pengiriman dari perusahaan Anda.' : 'Daftar tiket keluhan berstatus New yang perlu Anda tangani.'" />
            @if($isMonitoring)
            <div class="pl-complaint-meta">
                <span class="pl-complaint-meta-item"><i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i>{{ number_format($stats['on_process']) }} tiket aktif</span>
                <span class="pl-complaint-meta-divider"></span>
                <span class="pl-complaint-meta-item"><i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Data diperbarui {{ now()->format('d M Y, H:i') }}</span>
            </div>
            @endif
        </div>
        <div class="pl-complaint-heading-actions">
            @if($isMonitoring)<a class="btn btn-outline-primary" href="{{ route('customer-followups.index') }}"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Follow Up Customer</a>@endif
            <div class="pl-vendor-chip"><span class="pl-vendor-chip-icon"><i class="bi bi-building" aria-hidden="true"></i></span><span><small>VENDOR AKTIF</small><strong>{{ auth()->user()->vendor?->name ?: 'Vendor 3PL' }}</strong></span></div>
        </div>
    </header>

    @if(session('ok'))<div class="alert alert-success" role="status">{{ session('ok') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger pl-feedback" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><span>{{ $errors->first() }}</span>@if(session('import_error_report_token'))<a class="btn btn-sm btn-outline-danger ms-auto" href="{{ route('complaints.import.errors', session('import_error_report_token')) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Unduh Laporan Excel</a>@endif</div>@endif
    @if(session('import_result'))
        @php
            $importResult = session('import_result');
        @endphp
        <section class="alert {{ $importResult['failed'] ? 'alert-warning' : 'alert-success' }}" role="status">
            <strong>Import selesai: {{ $importResult['succeeded'] }} berhasil, {{ $importResult['failed'] }} gagal.</strong>
            @if($importResult['errors'])<ul class="mb-0 mt-2">@foreach($importResult['errors'] as $error)<li>Baris {{ $error['row'] ?: '—' }}{{ filled($error['ticket_no'] ?? '') ? ' · '.$error['ticket_no'] : '' }}: {{ $error['message'] }}</li>@endforeach</ul>@endif
        </section>
    @endif

    @if($isMonitoring)<section class="pl-monitor-stats" aria-label="Ringkasan complaint vendor">
        <article class="pl-monitor-stat pl-monitor-stat--process"><span class="pl-monitor-stat-icon"><i class="bi bi-arrow-repeat" aria-hidden="true"></i></span><div><span class="pl-monitor-stat-label">On Process</span><strong class="pl-monitor-stat-value">{{ number_format($stats['on_process']) }}</strong><span class="pl-monitor-stat-desc">Tiket aktif pada vendor Anda</span></div></article>
        <article class="pl-monitor-stat pl-monitor-stat--revision"><span class="pl-monitor-stat-icon"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></span><div><span class="pl-monitor-stat-label">Perlu Revisi</span><strong class="pl-monitor-stat-value">{{ number_format($stats['revision']) }}</strong><span class="pl-monitor-stat-desc">Dikembalikan VM untuk diperbaiki</span></div></article>
        <article class="pl-monitor-stat pl-monitor-stat--update"><span class="pl-monitor-stat-icon"><i class="bi bi-bell" aria-hidden="true"></i></span><div><span class="pl-monitor-stat-label">Update Baru</span><strong class="pl-monitor-stat-value">{{ number_format($stats['new_updates']) }}</strong><span class="pl-monitor-stat-desc">Menunggu tinjauan VM</span></div></article>
        <article class="pl-monitor-stat pl-monitor-stat--sla"><span class="pl-monitor-stat-icon"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span><div><span class="pl-monitor-stat-label">SLA Warning</span><strong class="pl-monitor-stat-value">{{ number_format($stats['sla_warning']) }}</strong><span class="pl-monitor-stat-desc">Mendekati batas waktu</span></div></article>
    </section>@endif

    <section @class(['pl-complaint-board', 'pl-task-list-board' => !$isMonitoring])>
        @if($isMonitoring)
        <form class="wcms-complaint-filters" method="get" action="{{ route('3pl.monitoring') }}" aria-label="Filter monitoring complaint">
            <div class="wcms-complaint-filter-fields">
                <div class="wcms-complaint-search-field">
                    <label class="form-label" for="monitor-search">Cari tiket atau nomor resi</label>
                    <div class="wcms-complaint-search-input"><i class="bi bi-search" aria-hidden="true"></i><input class="form-control" id="monitor-search" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nomor tiket, resi Wahana, atau resi 3PL"></div>
                </div>
                <div><label class="form-label" for="monitor-status">Status</label><select class="form-select" id="monitor-status" name="status"><option value="">Semua tiket aktif</option>
                    @foreach(['Dalam Penanganan'=>'Dalam Penanganan','Diajukan untuk Review VM'=>'Menunggu Review VM','Perlu Revisi'=>'Perlu Revisi','Revisi Penanganan'=>'Revisi Penanganan','Menunggu Follow-up Customer'=>'Menunggu Follow-up Customer','Menunggu Informasi CS'=>'Menunggu Informasi CS','Siap Ditutup'=>'Siap Ditutup'] as $value=>$label)<option value="{{ $value }}" @selected(($filters['status'] ?? '')===$value)>{{ $label }}</option>@endforeach
                </select></div>
                <div><label class="form-label" for="monitor-priority">Prioritas</label><select class="form-select" id="monitor-priority" name="priority"><option value="">Semua prioritas</option>@foreach(['Low','Medium','High','Critical'] as $priority)<option value="{{ $priority }}" @selected(($filters['priority'] ?? '')===$priority)>{{ $priority }}</option>@endforeach</select></div>
            </div>
            <div class="wcms-complaint-filter-bottom">
                <div class="wcms-complaint-date-fields">
                    <div><label class="form-label" for="monitor-from">Diterima dari</label><input class="form-control" id="monitor-from" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
                    <div><label class="form-label" for="monitor-to">Sampai</label><input class="form-control" id="monitor-to" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
                </div>
                <div class="wcms-complaint-filter-actions">
                    <a class="btn btn-outline-secondary" href="{{ route('3pl.monitoring') }}"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Reset</a>
                    <button class="btn btn-primary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i>Terapkan Filter</button>
                </div>
            </div>
        </form>
        @else
        <form class="wcms-complaint-filters" method="get" action="{{ route('3pl.complaints') }}" aria-label="Filter complaint saya">
            <div class="wcms-complaint-filter-fields">
                <div class="wcms-complaint-search-field"><label class="form-label" for="taskTicketSearch">Cari tiket atau nomor resi</label><div class="wcms-complaint-search-input"><i class="bi bi-search" aria-hidden="true"></i><input class="form-control" id="taskTicketSearch" type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Nomor tiket, resi Wahana, atau resi 3PL"></div></div>
                <div><label class="form-label" for="taskTicketStatus">Status</label><select class="form-select" id="taskTicketStatus" name="status"><option value="">Semua tiket baru</option><option value="New" @selected(($filters['status'] ?? '')==='New')>New</option></select></div>
                <div><label class="form-label" for="taskTicketPriority">Prioritas</label><select class="form-select" id="taskTicketPriority" name="priority"><option value="">Semua prioritas</option>@foreach(['Low','Medium','High','Critical'] as $priority)<option value="{{ $priority }}" @selected(($filters['priority'] ?? '')===$priority)>{{ $priority }}</option>@endforeach</select></div>
            </div>
            <div class="wcms-complaint-filter-bottom">
                <div class="wcms-complaint-date-fields wcms-complaint-date-fields--with-size">
                    <div><label class="form-label" for="taskTicketFrom">Dibuat dari</label><input class="form-control" id="taskTicketFrom" type="date" name="from" value="{{ $filters['from'] ?? '' }}"></div>
                    <div><label class="form-label" for="taskTicketTo">Sampai</label><input class="form-control" id="taskTicketTo" type="date" name="to" value="{{ $filters['to'] ?? '' }}"></div>
                    <div><label class="form-label" for="taskTicketPageSize">Baris</label><select class="form-select" id="taskTicketPageSize" name="per_page">@foreach([5,10,25,50] as $size)<option value="{{ $size }}" @selected($perPage===$size)>{{ $size }}</option>@endforeach</select></div>
                </div>
                <div class="wcms-complaint-filter-actions"><a class="btn btn-outline-secondary" href="{{ route('3pl.complaints') }}"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>Reset</a><button class="btn btn-primary" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i>Terapkan Filter</button></div>
            </div>
        </form>
        @endif

        @if($isMonitoring)
        <div class="wcms-complaint-list-heading">
            <div><div class="wcms-complaint-list-title"><h2 id="monitor-list-title">Daftar tiket aktif</h2><span class="wcms-complaint-count">{{ number_format($complaints->total()) }} tiket</span></div><p>Periksa progres dan SLA, lalu kirim hasil penanganan beserta bukti.</p></div>
            <a class="btn btn-outline-primary" href="{{ route('3pl.monitoring.export',request()->query()) }}"><i class="bi bi-download" aria-hidden="true"></i>Export Excel</a>
        </div>
        @endif
        @if(!$isMonitoring)
        <div class="wcms-complaint-list-heading">
            <div><div class="wcms-complaint-list-title"><h2 id="task-list-title">Complaint ditugaskan</h2><span class="wcms-complaint-count">{{ number_format($complaints->total()) }} tiket</span></div><p>Buka detail tiket atau pilih cara pengisian hasil penanganan.</p></div>
            <span class="wcms-complaint-queue-note"><i class="bi bi-inbox" aria-hidden="true"></i>Menunggu penanganan pertama</span>
        </div>
        <div class="table-responsive wcms-complaint-table-wrap" role="region" aria-labelledby="task-list-title" tabindex="0">
            <table class="table wcms-complaint-table pl-task-list-table">
                <thead><tr><th scope="col">No.</th><th scope="col">No. Tiket</th><th scope="col">No. Resi Wahana</th><th scope="col">No. Resi 3PL</th><th scope="col">Jenis Complaint</th><th scope="col">Tanggal Laporan</th><th scope="col">Update Terakhir</th><th scope="col">Priority</th><th scope="col">SLA</th><th scope="col">Tanggal Assignment</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                <tbody>
                    @forelse($complaints as $index => $complaint)
                        @php $inputRole = strtoupper((string) ($complaint->creator?->role ?? $complaint->source ?? '-')); @endphp
                        <tr>
                            <td class="wcms-complaint-index" data-label="No.">{{ $complaints->firstItem() + $index }}</td>
                            <td data-label="No. Tiket"><a class="wcms-complaint-ticket" href="{{ route('3pl.handling.show', [$complaint, 'method' => 'details']) }}#pl-review-summary">{{ $complaint->ticket_no }}</a></td>
                            <td data-label="No. Resi Wahana">{{ $complaint->waybill_no ?: '-' }}</td>
                            <td data-label="No. Resi 3PL">{{ $complaint->third_party_waybill ?: '-' }}</td>
                            <td data-label="Jenis Complaint">{{ $complaint->category ?: '—' }}<span class="wcms-complaint-secondary">Input oleh <strong>{{ in_array($inputRole, ['CS','VM'], true) ? $inputRole : '—' }}</strong></span></td>
                            <td data-label="Tanggal dibuat"><span class="wcms-complaint-update-date">{{ $complaint->created_at?->format('d M Y') ?: '—' }}</span><span class="wcms-complaint-secondary">{{ $complaint->created_at?->format('H:i') }}</span></td>
                            <td data-label="Update Terakhir">{{ $complaint->updated_at?->format('d M Y, H:i') ?: '-' }}</td><td data-label="Priority"><span class="wcms-complaint-badge wcms-complaint-badge--{{ match($complaint->priority) {'Critical'=>'danger','High'=>'warning','Medium'=>'info',default=>'neutral'} }}">{{ $complaint->priority ?: '-' }}</span></td>
                            <td data-label="SLA">@if($complaint->sla_deadline)<time data-sla-deadline="{{ $complaint->sla_deadline->toIso8601String() }}">{{ $complaint->sla_deadline->format('d M Y, H:i') }}</time>@else - @endif</td>
                            <td data-label="Tanggal Assignment">{{ $complaint->assignments->sortByDesc('assigned_at')->first()?->assigned_at?->format('d M Y, H:i') ?: '-' }}</td>
                            <td data-label="Status"><span class="wcms-complaint-badge">New</span></td>
                            <td class="wcms-complaint-action-cell" data-label="Aksi"><div class="wcms-complaint-row-actions"><a class="btn btn-sm btn-primary" href="{{ route('3pl.handling.show', [$complaint, 'method' => 'handle']) }}#pl-review-summary"><i class="bi bi-play-fill me-1" aria-hidden="true"></i>Tangani</a><a class="btn btn-sm btn-outline-secondary wcms-complaint-detail-icon" href="{{ route('3pl.handling.show', [$complaint, 'method' => 'details']) }}#pl-review-summary" title="Lihat Detail" aria-label="Lihat Detail"><i class="bi bi-eye me-1" aria-hidden="true"></i><span>Detail</span></a></div></td>
                        </tr>
                    @empty
                        <tr class="wcms-complaint-empty-row"><td colspan="10"><div class="wcms-complaint-empty"><span><i class="bi bi-inbox" aria-hidden="true"></i></span><h3>{{ $hasFilters ? 'Tidak ada tiket yang cocok' : 'Belum ada complaint ditugaskan' }}</h3><p>{{ $hasFilters ? 'Coba kata kunci lain atau reset filter untuk melihat complaint Anda.' : 'Complaint baru akan tampil setelah VM menugaskannya kepada vendor Anda.' }}</p>@if($hasFilters)<a class="btn btn-outline-primary" href="{{ route('3pl.complaints') }}">Reset Filter</a>@endif</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="wcms-complaint-footer"><span>Menampilkan {{ $complaints->firstItem() ?? 0 }}–{{ $complaints->lastItem() ?? 0 }} dari {{ number_format($complaints->total()) }} tiket</span>@if($complaints->hasPages())<div>{{ $complaints->links('pagination::bootstrap-5') }}</div>@endif</footer>
        @else
        <div class="table-responsive wcms-complaint-table-wrap" role="region" aria-labelledby="monitor-list-title" tabindex="0">
            <table class="table wcms-complaint-table">
                <colgroup>
                    <col class="pl-monitor-col-index">
                    <col class="pl-monitor-col-ticket">
                    <col class="pl-monitor-col-waybill">
                    <col class="pl-monitor-col-third-party-waybill">
                    <col class="pl-monitor-col-category">
                    <col class="pl-monitor-col-handling">
                    <col class="pl-monitor-col-update">
                    <col class="pl-monitor-col-priority">
                    <col class="pl-monitor-col-sla">
                    <col class="pl-monitor-col-status">
                    <col class="pl-monitor-col-actions">
                </colgroup>
                <thead><tr><th scope="col">No.</th><th scope="col">No. Tiket</th><th scope="col">No. Resi Wahana</th><th scope="col">No. Resi 3PL</th><th scope="col">Jenis Complaint</th><th scope="col">Jenis Penanganan Terakhir</th><th scope="col">Update Terakhir</th><th scope="col">Priority</th><th scope="col">SLA / Deadline</th><th scope="col">Status</th><th scope="col">Aksi</th></tr></thead>
                <tbody>
                    @forelse($complaints as $index => $complaint)
                        @php
                            $latestAssignment = $complaint->assignments->sortByDesc('assigned_at')->first();
                            $latestHandling = $complaint->handlings->whereIn('status', ['Submitted', 'Progress'])->sortByDesc('version')->first();
                            $displayStatus = $complaint->statusForRole('3pl') === 'Perlu Revisi' ? 'Perlu Revisi' : $complaint->simpleStatusForRole('3pl');
                            $statusTone = match($displayStatus) { 'New' => 'new', 'On Process' => 'working', 'Perlu Revisi', 'Ditolak' => 'revision', 'Closed' => 'closed', default => $statusTones[$complaint->status] ?? 'waiting' };
                            $slaRemaining = $complaint->sla_deadline ? (int) now()->diffInSeconds($complaint->sla_deadline, false) : null;
                            $revisionReason = $complaint->threepl_status_reason ?: $complaint->revisions->where('type', 'handling')->sortByDesc('created_at')->first()?->reason;
                        @endphp
                        <tr>
                            <td class="wcms-complaint-index" data-label="No.">{{ $complaints->firstItem() + $index }}</td>
                            <td data-label="No. Tiket"><a class="wcms-complaint-ticket" href="{{ route('3pl.handling.show',$complaint) }}#pl-review-summary">{{ $complaint->ticket_no }}</a></td>
                            <td data-label="No. Resi Wahana">{{ $complaint->waybill_no ?: '-' }}</td>
                            <td data-label="No. Resi 3PL">{{ $complaint->third_party_waybill ?: '-' }}</td>
                            <td data-label="Jenis Complaint" title="{{ $complaint->category ?: 'Jenis complaint tidak tersedia' }}">{{ $complaint->category ?: '—' }}</td>
                            <td data-label="Jenis Penanganan Terakhir">{{ $latestHandling ? $latestHandling->action.($latestHandling->action_other ? ': '.$latestHandling->action_other : '') : '-' }}</td>
                            <td class="pl-monitor-update-cell" data-label="Update terakhir">
                                @if($latestHandling)
                                    <time class="pl-monitor-update-date" datetime="{{ ($latestHandling->submitted_at ?: $latestHandling->created_at)?->toIso8601String() }}">{{ ($latestHandling->submitted_at ?: $latestHandling->created_at)?->format('d M Y, H:i') }}</time>
                                    <span class="pl-monitor-update-description">{{ $latestHandling->action }}{{ $latestHandling->action_other ? ': '.$latestHandling->action_other : '' }}</span>
                                    @if(in_array($latestHandling->status, ['Submitted', 'Progress'], true) && !$latestHandling->review_status)<span class="wcms-complaint-badge wcms-complaint-badge--info">Update Baru</span>@endif
                                @else
                                    <span class="pl-monitor-update-description">Belum ada update</span>
                                @endif
                            </td>
                            <td data-label="Priority"><span class="wcms-complaint-badge">{{ $complaint->priority ?: '-' }}</span></td>
                            <td data-label="SLA / Deadline">
                                @if($complaint->sla_deadline)
                                    <span class="wcms-complaint-badge wcms-complaint-badge--{{ $slaRemaining < 0 ? 'danger' : ($slaRemaining <= 86400 ? 'warning' : 'neutral') }}"><i class="bi bi-clock" aria-hidden="true"></i>{{ $slaRemaining < 0 ? 'Overdue · '.abs((int) ceil($slaRemaining / 3600)).' jam' : (int) ceil($slaRemaining / 3600).' jam lagi' }}</span>
                                    <time class="wcms-complaint-secondary" datetime="{{ $complaint->sla_deadline->toIso8601String() }}" data-sla-deadline="{{ $complaint->sla_deadline->toIso8601String() }}">{{ $complaint->sla_deadline->format('d M Y, H:i') }}</time>
                                @else
                                    <span class="wcms-complaint-secondary">Belum ditetapkan</span>
                                @endif
                            </td>
                            <td data-label="Status"><span class="wcms-complaint-badge wcms-complaint-badge--{{ $statusTone }}">{{ $displayStatus }}</span>@if($displayStatus==='Perlu Revisi' && $revisionReason)<small class="wcms-complaint-revision">{{ $revisionReason }}</small>@endif</td>
                            <td class="wcms-complaint-action-cell" data-label="Aksi"><div class="wcms-complaint-row-actions">
                                <button class="btn btn-sm btn-primary" type="button" data-bs-toggle="modal" data-bs-target="#plMonitoringUpdateModal" data-update-url="{{ route('3pl.handling.save',$complaint) }}" data-ticket-no="{{ $complaint->ticket_no }}" data-category="{{ $complaint->category }}" data-waybill="{{ $complaint->waybill_no }}" data-priority="{{ $complaint->priority }}" data-deadline="{{ $complaint->sla_deadline?->format('d M Y, H:i') }}" data-latest-action="{{ $latestHandling?->action }}" data-latest-result="{{ $latestHandling?->investigation }}" data-history-count="{{ $complaint->handlings->where('status','Submitted')->count() }}" data-revision="{{ $displayStatus==='Perlu Revisi' ? '1' : '0' }}"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Update Penanganan</button>
                                <a class="btn btn-sm btn-outline-secondary wcms-complaint-detail-icon" href="{{ route('3pl.handling.show', $complaint) }}#pl-review-summary" data-bs-toggle="tooltip" data-bs-placement="top" title="Lihat Detail" aria-label="Lihat Detail"><i class="bi bi-eye" aria-hidden="true"></i><span class="visually-hidden">Lihat Detail</span></a>
                            </div></td>
                        </tr>
                    @empty
                        <tr class="wcms-complaint-empty-row"><td colspan="11"><div class="wcms-complaint-empty"><span><i class="bi bi-inbox" aria-hidden="true"></i></span><h3>{{ $hasFilters ? 'Tidak ada complaint yang cocok' : 'Belum ada tiket yang sedang diproses' }}</h3><p>{{ $hasFilters ? 'Coba kata kunci lain atau reset filter untuk melihat semua tiket aktif.' : 'Tiket akan tampil di sini setelah penanganan pertama dikirim.' }}</p>@if($hasFilters)<a class="btn btn-outline-primary" href="{{ route('3pl.monitoring') }}">Reset Filter</a>@endif</div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="wcms-complaint-footer"><span>Menampilkan {{ $complaints->firstItem() ?? 0 }}–{{ $complaints->lastItem() ?? 0 }} dari {{ number_format($complaints->total()) }} tiket</span>@if($complaints->hasPages())<div>{{ $complaints->links('pagination::bootstrap-5') }}</div>@endif</footer>
        @endif
    </section>
</section>

@if(!$isMonitoring && isset($inputComplaints))
<section class="panel p-4 mt-4" aria-labelledby="threepl-input-title">
    <div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 id="threepl-input-title" class="h5 mb-1">Tiket Input 3PL</h2><p class="text-secondary mb-0">Tiket yang dibuat langsung oleh akun 3PL Anda.</p></div><span class="badge rounded-pill text-bg-primary">{{ number_format($inputComplaints->total()) }} tiket</span></div>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>No. Tiket</th><th>Resi Wahana</th><th>Jenis Kendala</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
    @forelse($inputComplaints as $ticket)<tr><td><a class="fw-semibold" href="{{ route('3pl.handling.show',$ticket) }}">{{ $ticket->ticket_no }}</a></td><td>{{ $ticket->waybill_no ?: '—' }}</td><td>{{ $ticket->category ?: '—' }}</td><td><span class="wcms-complaint-badge">{{ $ticket->statusForRole('3pl') }}</span></td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('3pl.handling.show',$ticket) }}">Review</a></td></tr>
    @empty<tr><td colspan="5" class="text-center text-secondary py-4">Belum ada tiket input 3PL.</td></tr>@endforelse
    </tbody></table></div>{{ $inputComplaints->links() }}
</section>
@endif

@if(false && !$isMonitoring && isset($historyComplaints))
<section class="panel p-4 mt-4" aria-labelledby="threepl-history-title">
    <div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 id="threepl-history-title" class="h5 mb-1">Riwayat Kendala</h2><p class="text-secondary mb-0">Kendala yang sudah dijawab CS dan ditutup pada tiket yang sama.</p></div><span class="badge rounded-pill text-bg-success">{{ number_format($historyComplaints->total()) }} tiket</span></div>
    <div class="table-responsive"><table class="table align-middle"><thead><tr><th>ID Tiket</th><th>Jenis Kendala</th><th>Respons CS</th><th>Status</th><th>Selesai</th></tr></thead><tbody>
    @forelse($historyComplaints as $ticket)
        @php($latestResponse=$ticket->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('created_at')->first())
        <tr><td><a class="fw-semibold" href="{{ route('3pl.handling.show',$ticket) }}">{{ $ticket->ticket_no }}</a></td><td>{{ $ticket->category ?: '-' }}</td><td>{{ \Illuminate\Support\Str::limit($latestResponse?->result ?: $ticket->follow_up_result ?: '-', 120) }}</td><td><span class="badge text-bg-success">Selesai</span></td><td>{{ $ticket->closed_at?->format('d M Y, H:i') ?: '-' }}</td></tr>
    @empty<tr><td colspan="5" class="text-center text-secondary py-4">Belum ada riwayat kendala.</td></tr>@endforelse
    </tbody></table></div>{{ $historyComplaints->links() }}
</section>
@endif

@if($isMonitoring)
<div class="modal fade wcms-complaint-update-modal" id="plMonitoringUpdateModal" tabindex="-1" aria-labelledby="plMonitoringUpdateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
            <form class="modal-content border-0 rounded-4 shadow" method="post" enctype="multipart/form-data" data-monitoring-update-form data-wcms-confirm="Kirim update penanganan ini kepada VM?" data-wcms-confirm-title="Kirim update penanganan" data-wcms-confirm-submit="Ya, Kirim Update">
            @csrf
            <input type="hidden" name="intent" value="submit"><input type="hidden" name="source" value="monitoring"><input type="hidden" name="input_method" value="manual"><input type="hidden" name="evidence_method" value="none" data-monitoring-evidence-method>
            <div class="modal-header"><div><h2 class="modal-title fs-5" id="plMonitoringUpdateTitle">Kirim Update Penanganan</h2><p class="small mb-0 text-secondary">Tiket <strong id="plMonitorTicket"></strong></p></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
            <div class="modal-body"><label class="form-label fw-semibold" for="plMonitorAction">Jenis Penanganan 3PL <span class="text-danger">*</span></label><select class="form-select mb-3" name="action" id="plMonitorAction" required><option value="">Pilih jenis penanganan</option>@foreach(\App\Models\Handling::THREEPL_HANDLING_TYPES as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select><div id="plMonitorActionOtherWrap" hidden><label class="form-label" for="plMonitorActionOther">Penjelasan tambahan <span class="text-danger">*</span></label><input class="form-control mb-3" name="action_other" id="plMonitorActionOther" maxlength="500" placeholder="Jelaskan jenis penanganan lainnya"></div><label class="form-label fw-semibold" for="plMonitorEvidence">Bukti Pendukung</label><div class="pl-monitor-dropzone" data-monitoring-dropzone tabindex="0"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i><span>Tarik file ke sini atau klik untuk memilih</span><small>Foto/video, maksimal 50 MB per file</small><input class="visually-hidden" id="plMonitorEvidence" type="file" name="evidence_files[]" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime" multiple></div><div class="pl-monitor-file-preview" data-monitoring-file-preview></div><p class="form-text mb-0 mt-2">Update disimpan sebagai riwayat baru pada tiket yang sama.</p></div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Kirim Update ke VM</button></div>
        </form>
    </div>
</div>
@endif

<div class="modal fade wcms-handling-method-modal" id="handlingMethodModal" tabindex="-1" aria-labelledby="handlingMethodModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <div class="d-flex align-items-start gap-3">
                    <span class="handling-method-header-icon"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="modal-title" id="handlingMethodModalLabel">Pilih Metode Penanganan</h2>
                        <p class="mb-0 mt-1">Pilih cara pengisian untuk tiket <strong data-method-ticket-label></strong>.</p>
                    </div>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body pt-3">
                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <a class="card handling-method-card handling-method-card--manual h-100 text-decoration-none" data-method-manual href="#">
                            <span class="handling-method-icon"><i class="bi bi-file-earmark-text" aria-hidden="true"></i><i class="bi bi-pencil-fill handling-method-icon-pencil" aria-hidden="true"></i></span>
                            <strong>Input Manual</strong>
                            <span class="small">Isi hasil penanganan complaint secara langsung melalui formulir.</span>
                            <span class="btn btn-primary mt-auto">Buka Form Manual<i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
                        </a>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="card handling-method-card handling-method-card--excel h-100">
                            <span class="handling-method-icon"><i class="bi bi-file-earmark-excel-fill" aria-hidden="true"></i></span>
                            <strong>Import Excel</strong>
                            <span class="small">Download template, isi file, dan upload hasil penanganan.</span>
                            <a class="btn btn-sm btn-outline-primary mt-3" data-method-template href="#"><i class="bi bi-download me-1" aria-hidden="true"></i>Download Template</a>
                            <form method="post" action="{{ route('3pl.handling.import.preview.submit') }}" enctype="multipart/form-data" class="mt-auto" data-method-upload-form>
                                @csrf
                                <input type="hidden" name="selected_complaint_id" data-method-ticket-id>
                                <input type="file" name="excel_file" accept=".xlsx,.xls" class="visually-hidden" data-method-file required>
                                <div class="handling-dropzone mt-3" data-method-dropzone>
                                    <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i>
                                    <span class="small">Pilih atau tarik file Excel ke sini</span>
                                    <button class="btn btn-sm btn-outline-primary w-100 mt-2" type="button" data-method-choose><i class="bi bi-folder2-open me-1" aria-hidden="true"></i>Pilih File Excel</button>
                                </div>
                                <div class="handling-file-info mt-2">
                                    <small class="text-secondary" data-method-filename>Format .xlsx atau .xls, maksimal 5 MB.</small>
                                    <button class="btn btn-sm btn-link text-danger p-0 flex-shrink-0" type="button" data-method-clear hidden>Hapus File</button>
                                </div>
                                <button class="btn btn-primary w-100 mt-2" type="submit" data-method-preview disabled>Preview Data</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer handling-method-footer">
                <i class="bi bi-info-circle-fill" aria-hidden="true"></i>
                <span>Setiap penyimpanan akan mencatat riwayat baru dengan waktu otomatis.</span>
            </div>
        </div>
    </div>
</div>
@push('scripts')
<script>
document.querySelector('[data-task-page-size]')?.addEventListener('change', function () { this.form.submit(); });
document.getElementById('handlingMethodModal')?.addEventListener('show.bs.modal', function (event) {
    const trigger = event.relatedTarget;
    this.querySelector('[data-method-manual]').href = trigger?.dataset.manualUrl || '#';
    this.querySelector('[data-method-template]').href = trigger?.dataset.templateUrl || '#';
    this.querySelector('[data-method-ticket-label]').textContent = trigger?.dataset.ticketNo || '';
    this.querySelector('[data-method-ticket-id]').value = trigger?.dataset.ticketId || '';
    this.querySelector('[data-method-file]').value = '';
    this.querySelector('[data-method-filename]').textContent = 'Format .xlsx atau .xls, maksimal 5 MB.';
    this.querySelector('[data-method-preview]').disabled = true;
    this.querySelector('[data-method-clear]').hidden = true;
});
document.querySelector('[data-method-choose]')?.addEventListener('click', function () { this.closest('form').querySelector('[data-method-file]').click(); });
const setHandlingExcelFile = (form, file) => {
    const input = form.querySelector('[data-method-file]');
    const preview = form.querySelector('[data-method-preview]');
    const label = form.querySelector('[data-method-filename]');
    const clear = form.querySelector('[data-method-clear]');
    if (file) { const transfer = new DataTransfer(); transfer.items.add(file); input.files = transfer.files; }
    else input.value = '';
    const selected = input.files?.[0];
    const validExtension = selected && /\.(xlsx|xls)$/i.test(selected.name);
    const validSize = selected && selected.size <= 5 * 1024 * 1024;
    label.textContent = !selected ? 'Format .xlsx atau .xls, maksimal 5 MB.' : `${selected.name} · ${(selected.size / 1024 / 1024).toFixed(2)} MB`;
    preview.disabled = !(validExtension && validSize);
    clear.hidden = !selected;
};
document.querySelector('[data-method-file]')?.addEventListener('change', function () {
    setHandlingExcelFile(this.closest('form'), this.files?.[0]);
});
document.querySelector('[data-method-clear]')?.addEventListener('click', function () { setHandlingExcelFile(this.closest('form'), null); });
const updateModal = document.getElementById('plMonitoringUpdateModal');
const updateForm = updateModal?.querySelector('[data-monitoring-update-form]');
updateModal?.addEventListener('show.bs.modal', event => {
    const trigger = event.relatedTarget;
    updateForm.action = trigger?.dataset.updateUrl || '';
    updateModal.querySelector('#plMonitorTicket').textContent = trigger?.dataset.ticketNo || '';
    updateModal.querySelector('#plMonitorAction').value = '';
    updateModal.querySelector('#plMonitorActionOther').value = '';
    updateModal.querySelector('#plMonitorActionOther').required = false;
    updateModal.querySelector('#plMonitorActionOtherWrap').hidden = true;
    updateModal.querySelector('#plMonitorEvidence').value = '';
    updateModal.querySelector('[data-monitoring-evidence-method]').value = 'none';
    monitoringFiles = [];
    renderMonitoringFiles();
    updateForm.classList.remove('was-validated');
});
updateModal?.querySelector('#plMonitorAction')?.addEventListener('change', event => { const other = event.target.value === 'Lainnya'; const input = updateModal.querySelector('#plMonitorActionOther'); updateModal.querySelector('#plMonitorActionOtherWrap').hidden = !other; input.required = other; });
const monitoringDropzone = updateModal?.querySelector('[data-monitoring-dropzone]');
const monitoringEvidence = updateModal?.querySelector('#plMonitorEvidence');
const monitoringPreview = updateModal?.querySelector('[data-monitoring-file-preview]');
let monitoringFiles = [];
const renderMonitoringFiles = () => { if (!monitoringEvidence || !monitoringPreview) return; const transfer = new DataTransfer(); monitoringFiles.forEach(file => transfer.items.add(file)); monitoringEvidence.files = transfer.files; monitoringPreview.replaceChildren(); monitoringFiles.forEach((file, index) => { const item = document.createElement('div'); const label = document.createElement('span'); label.textContent = `${file.name} · ${(file.size / 1024 / 1024).toFixed(2)} MB`; const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn btn-sm btn-link text-danger p-0'; remove.textContent = 'Hapus'; remove.addEventListener('click', () => { monitoringFiles.splice(index, 1); renderMonitoringFiles(); }); item.append(label, remove); monitoringPreview.append(item); }); };
monitoringEvidence?.addEventListener('change', () => { monitoringFiles = Array.from(monitoringEvidence.files || []); renderMonitoringFiles(); });
monitoringDropzone?.addEventListener('click', () => monitoringEvidence?.click());
monitoringDropzone?.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); monitoringEvidence?.click(); } });
monitoringDropzone?.addEventListener('dragover', event => { event.preventDefault(); monitoringDropzone.classList.add('is-dragover'); });
monitoringDropzone?.addEventListener('dragleave', () => monitoringDropzone.classList.remove('is-dragover'));
monitoringDropzone?.addEventListener('drop', event => { event.preventDefault(); monitoringDropzone.classList.remove('is-dragover'); monitoringFiles = Array.from(event.dataTransfer?.files || []); renderMonitoringFiles(); });
updateForm?.addEventListener('submit', event => {
    const evidence = updateModal?.querySelector('#plMonitorEvidence');
    const evidenceMethod = updateModal?.querySelector('[data-monitoring-evidence-method]');
    if (evidenceMethod) evidenceMethod.value = evidence?.files?.length ? 'file' : 'none';
    if (!updateForm.checkValidity()) { event.preventDefault(); updateForm.classList.add('was-validated'); updateForm.querySelector(':invalid')?.focus(); return; }
});
const handlingDropzone = document.querySelector('[data-method-dropzone]');
handlingDropzone?.addEventListener('dragover', event => { event.preventDefault(); handlingDropzone.classList.add('is-dragover'); });
handlingDropzone?.addEventListener('dragleave', () => handlingDropzone.classList.remove('is-dragover'));
handlingDropzone?.addEventListener('drop', event => { event.preventDefault(); handlingDropzone.classList.remove('is-dragover'); setHandlingExcelFile(handlingDropzone.closest('form'), event.dataTransfer?.files?.[0]); });
</script>
@endpush
@endsection
