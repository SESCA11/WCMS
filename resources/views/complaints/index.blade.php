@extends('layout')
@section('content')
@php
    $showVendor = request()->routeIs('vm.verification', 'vm.monitoring', 'complaints.monitoring', '3pl.complaints');
    $showCountdown = request()->routeIs('vm.monitoring', 'complaints.monitoring', '3pl.complaints');
    $isMonitoring = request()->routeIs('vm.monitoring', 'complaints.monitoring');
    $isVmTicketList = auth()->user()->role === 'vm' && request()->routeIs('complaints.list');
    $isVmMonitoring = auth()->user()->role === 'vm' && request()->routeIs('vm.monitoring');
    $isVmWorkflowPage = auth()->user()->role === 'vm' && request()->routeIs('vm.verification', 'vm.monitoring');
    $isVmVerificationQueue = auth()->user()->role === 'vm' && request()->routeIs('vm.verification');
    $isCsTicketList = auth()->user()->role === 'cs' && request()->routeIs('complaints.list');
    $isCsMonitoring = auth()->user()->role === 'cs' && request()->routeIs('complaints.monitoring');
    $isCsFollowupList = auth()->user()->role === 'cs' && request()->routeIs('complaints.followup.index');
    $useMonitoringSlaTypography = $isMonitoring || $isCsTicketList || $isCsFollowupList;
@endphp
<x-ui.page-heading eyebrow="{{ strtoupper(auth()->user()->role) }} · {{ $title }}" :title="$title" :description="$description">
    @if(auth()->user()->role === 'cs')
        <a href="{{ route('complaints.create') }}" class="btn btn-wahana">
            @if($isMonitoring)<i class="bi bi-plus-lg me-2" aria-hidden="true"></i>@endif
            Input Komplain
        </a>
    @endif
    @if(in_array(auth()->user()->role, ['cs','vm'], true) && !$isVmMonitoring)
        <a href="{{ route('complaints.export.csv', array_merge($isVmVerificationQueue ? array_merge(request()->query(), ['verification_queue' => '1']) : request()->query(), ['format' => 'xlsx'])) }}" class="btn btn-outline-primary"><i class="bi bi-download me-1" aria-hidden="true"></i>Export Excel</a>
    @endif
</x-ui.page-heading>
@if(session('import_error_report_token'))
    <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="status"><span>Beberapa baris Excel gagal diproses. Unduh laporan untuk melihat detailnya.</span><a class="btn btn-sm btn-outline-primary" href="{{ route('complaints.import.errors', session('import_error_report_token')) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Unduh Laporan Error</a></div>
@endif
<div @class(['panel', 'p-4' => !$isMonitoring, 'monitoring-panel' => $isMonitoring, 'vm-monitoring-page' => $isVmMonitoring, 'cs-ticket-panel' => $isCsTicketList])>
    @if($isMonitoring && !$isVmMonitoring)
        <div class="monitoring-summary">
            <div>
                <span class="monitoring-summary-label">Ringkasan pemantauan</span>
                <strong>{{ number_format($complaints->total()) }} <span>tiket ditemukan</span></strong>
            </div>
            <span class="monitoring-summary-period"><i class="bi bi-arrow-repeat" aria-hidden="true"></i> Data terkini</span>
        </div>
    @endif
    @if($isCsTicketList)
        <div class="cs-ticket-summary">
            <div class="cs-ticket-summary-icon"><i class="bi bi-ticket-perforated" aria-hidden="true"></i></div>
            <div class="cs-ticket-summary-copy">
                <strong>Ringkasan tiket</strong>
                <span>Daftar tiket yang Anda buat dan dapat tindak lanjuti.</span>
            </div>
            <span class="cs-ticket-summary-count">{{ number_format($complaints->total()) }} tiket</span>
        </div>
    @endif
    @if($isVmTicketList)
        @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        <div class="vm-ticket-cards-summary"><span><i class="bi bi-ticket-perforated" aria-hidden="true"></i> Tiket menunggu verifikasi</span><strong>{{ number_format($complaints->total()) }} tiket</strong></div>
    @endif
    @if($isVmMonitoring)
        @php
                $activeAdvancedFilterCount = collect(['category', 'input_by', 'reporting_vendor_id', 'sla_status', 'from', 'to'])->filter(fn ($key) => request()->filled($key))->count();
        @endphp
        <section class="vm-monitoring-kpis" aria-label="Ringkasan monitoring">
            @foreach([
                ['review','Menunggu Review','bi-hourglass-split','amber'],
                ['followup','Follow-up CS','bi-chat-dots','blue'],
                ['revision','Revisi 3PL','bi-arrow-repeat','violet'],
            ] as [$key,$label,$icon,$tone])
                <article class="vm-monitoring-kpi vm-monitoring-kpi--{{ $tone }}"><span class="vm-monitoring-kpi-icon"><i class="bi {{ $icon }}" aria-hidden="true"></i></span><span class="vm-monitoring-kpi-copy"><small>{{ $label }}</small><strong>{{ number_format($monitoringStats[$key]) }}</strong></span></article>
            @endforeach
        </section>
        <nav class="vm-workflow-strip" aria-label="Alur penanganan complaint">
            <span class="vm-workflow-step vm-workflow-step--active"><i class="bi bi-inbox" aria-hidden="true"></i><b>Masuk</b><small>Tiket diterima</small></span>
            <i class="bi bi-chevron-right vm-workflow-arrow" aria-hidden="true"></i>
            <span class="vm-workflow-step"><i class="bi bi-patch-check" aria-hidden="true"></i><b>Verifikasi</b><small>Validasi data & prioritas</small></span>
            <i class="bi bi-chevron-right vm-workflow-arrow" aria-hidden="true"></i>
            <span class="vm-workflow-step"><i class="bi bi-truck" aria-hidden="true"></i><b>Penanganan</b><small>3PL mengerjakan tiket</small></span>
            <i class="bi bi-chevron-right vm-workflow-arrow" aria-hidden="true"></i>
            <span class="vm-workflow-step"><i class="bi bi-check2-circle" aria-hidden="true"></i><b>Review & selesai</b><small>Keputusan VM</small></span>
        </nav>
        <form method="get" class="vm-monitoring-filterbar">
            <label class="vm-monitoring-filter-search"><i class="bi bi-search" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Tiket, resi, agen, PIC, atau 3PL..." aria-label="Cari tiket, resi, agen, PIC, atau 3PL"></label>
            <label class="vm-monitoring-filter-select"><span>3PL / Vendor</span><select name="vendor_id"><option value="">Semua vendor</option>@foreach($monitoringVendors as $vendor)<option value="{{ $vendor->id }}" @selected((string)request('vendor_id')===(string)$vendor->id)>{{ $vendor->name }}</option>@endforeach</select></label>
            <label class="vm-monitoring-filter-select"><span>3PL Pelapor</span><select name="reporting_vendor_id"><option value="">Semua pelapor</option>@foreach($monitoringVendors as $vendor)<option value="{{ $vendor->id }}" @selected((string)request('reporting_vendor_id')===(string)$vendor->id)>{{ $vendor->name }}</option>@endforeach</select></label>
            <label class="vm-monitoring-filter-select"><span>Status</span><select name="status"><option value="">Semua status aktif</option>@foreach(['Dalam Penanganan'=>'Dalam Penanganan','Diajukan untuk Review VM'=>'Menunggu Review','Menunggu Follow-up Customer'=>'Follow-up Customer','Menunggu Informasi CS'=>'Menunggu Informasi CS','Perlu Revisi'=>'Perlu Revisi','Revisi Penanganan'=>'Revisi Penanganan','Siap Ditutup'=>'Siap Ditutup'] as $status => $label)<option value="{{ $status }}" @selected(request('status')===$status)>{{ $label }}</option>@endforeach</select></label>
            <label class="vm-monitoring-filter-select"><span>Prioritas</span><select name="priority"><option value="">Semua prioritas</option>@foreach(['Critical','High','Medium','Low'] as $priority)<option value="{{ $priority }}" @selected(request('priority')===$priority)>{{ $priority }}</option>@endforeach</select></label>
            <details class="vm-monitoring-advanced-filter" @if($activeAdvancedFilterCount) open @endif>
                <summary>Filter Lanjutan @if($activeAdvancedFilterCount)<span>{{ $activeAdvancedFilterCount }} aktif</span>@endif</summary>
                <div class="vm-monitoring-advanced-grid">
                    <label class="vm-monitoring-filter-select"><span>Jenis Complaint</span><select name="category"><option value="">Semua jenis</option>@foreach($monitoringCategories as $category)<option value="{{ $category->name }}" @selected(request('category')===$category->name)>{{ $category->name }}</option>@endforeach</select></label>
                    <label class="vm-monitoring-filter-select"><span>Input oleh</span><select name="input_by"><option value="">Semua pembuat</option>@foreach($monitoringCreators as $creator)<option value="{{ $creator->id }}" @selected((string)request('input_by')===(string)$creator->id)>{{ $creator->name }} ({{ strtoupper($creator->role) }})</option>@endforeach</select></label>
                    <label class="vm-monitoring-filter-select"><span>Status SLA</span><select name="sla_status"><option value="">Semua SLA</option><option value="warning" @selected(request('sla_status')==='warning')>Warning</option><option value="breach" @selected(request('sla_status')==='breach')>Breach</option><option value="on_track" @selected(request('sla_status')==='on_track')>Aman</option><option value="no_deadline" @selected(request('sla_status')==='no_deadline')>Belum ada deadline</option></select></label>
                    <label class="vm-monitoring-filter-select"><span>Dari tanggal assignment</span><input type="date" name="from" value="{{ request('from') }}"></label>
                    <label class="vm-monitoring-filter-select"><span>Sampai tanggal assignment</span><input type="date" name="to" value="{{ request('to') }}"></label>
                </div>
            </details>
            <button class="btn vm-monitoring-apply" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Terapkan</button>
            <div class="vm-monitoring-filter-tools">
                @if(request()->hasAny(['search','vendor_id','reporting_vendor_id','status','category','priority','input_by','sla_status','from','to','period']))<a href="{{ route('vm.monitoring') }}" class="btn vm-monitoring-refresh" aria-label="Reset filter">Reset</a>@endif
                <a href="{{ route('vm.monitoring.export', array_merge(request()->except('page'), ['format'=>'xlsx'])) }}" class="btn vm-monitoring-export"><i class="bi bi-download me-1" aria-hidden="true"></i>Export Excel</a>
                <a href="{{ route('vm.monitoring', request()->query()) }}" class="btn vm-monitoring-refresh" aria-label="Muat ulang monitoring" title="Muat ulang"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></a>
            </div>
        </form>
    @endif
    @unless($isVmMonitoring)
    @if($isVmTicketList)
    <form method="get" class="vm-ticket-filters">
        @if(request()->filled('period'))<input type="hidden" name="period" value="{{ request('period') }}">@endif
        @if(request()->filled('per_page'))<input type="hidden" name="per_page" value="{{ request('per_page') }}">@endif
        <label class="vm-ticket-filter-search"><span>Cari tiket atau resi</span><span class="vm-ticket-search-control"><i class="bi bi-search" aria-hidden="true"></i><input name="search" value="{{ request('search') }}" placeholder="Nomor tiket / nomor resi" aria-label="Cari nomor tiket atau resi"></span></label>
        <label><span>Status antrean</span><select name="status"><option value="">Semua status</option>@foreach(['New','Baru','Menunggu Verifikasi','Siap Assignment'] as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ \App\Models\Complaint::workflowStatusLabel($status,'vm') }}</option>@endforeach</select></label>
        <label><span>Nama 3PL</span><select name="vendor_id"><option value="">Semua 3PL</option>@foreach($ticketListVendors as $vendor)<option value="{{ $vendor->id }}" @selected((string)request('vendor_id')===(string)$vendor->id)>{{ $vendor->name }}</option>@endforeach</select></label>
        <label><span>Input Oleh</span><select name="input_by"><option value="">CS, VM, dan 3PL</option><option value="cs" @selected(request('input_by')==='cs')>CS</option><option value="vm" @selected(request('input_by')==='vm')>VM</option><option value="3pl" @selected(request('input_by')==='3pl')>3PL</option></select></label>
        <label><span>Dari tanggal</span><input type="date" name="from" value="{{ request('from') }}"></label>
        <label><span>Sampai tanggal</span><input type="date" name="to" value="{{ request('to') }}"></label>
        <div class="vm-ticket-filter-actions"><button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Terapkan</button>@if(request()->hasAny(['search','status','vendor_id','input_by','from','to']))<a class="btn btn-light" href="{{ route('complaints.list') }}">Reset</a>@endif</div>
    </form>
    @else
    <form class="row g-2 mb-3 monitoring-filter">
        <div class="col-md-5">
            <div class="monitoring-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <input class="form-control" name="search" value="{{ request('search') }}" placeholder="{{ $isVmTicketList ? 'Cari resi, nama agen, atau tiket' : 'Cari tiket atau nomor resi' }}" aria-label="Cari tiket atau nomor resi">
            </div>
        </div>
        <div class="col-md-3">
            <div class="monitoring-status-select">
                <i class="bi bi-funnel" aria-hidden="true"></i>
                <select class="form-select" name="status" aria-label="Filter berdasarkan status"><option value="">Semua status</option>@foreach($isVmVerificationQueue ? ['New','Baru','Menunggu Verifikasi','Siap Assignment'] : ($isVmTicketList ? ['New','Baru','Menunggu Verifikasi','Perlu Revisi Data','Siap Assignment','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup','Closed','Rejected'] : ['New','Menunggu Verifikasi','Perlu Revisi Data','Siap Assignment','Dalam Penanganan','Diajukan untuk Review VM','Menunggu Follow-up Customer','Menunggu Informasi CS','Siap Ditutup','Rejected']) as $status)<option value="{{ $status }}" @selected(request('status')===$status)>{{ \App\Models\Complaint::workflowStatusLabel($status,auth()->user()->role) }}</option>@endforeach</select>
            </div>
        </div>
        <div class="col-md-2"><button class="btn btn-outline-primary w-100 monitoring-filter-button" type="submit"><i class="bi bi-sliders me-1" aria-hidden="true"></i> Terapkan</button></div>
        @if($isMonitoring && (request()->filled('search') || request()->filled('status')))
            <div class="col-md-2"><a class="btn btn-light w-100 monitoring-reset-button" href="{{ request()->url() }}"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i> Reset</a></div>
        @endif
    </form>
    @endif
    @endunless
    @if($isMonitoring && !$isVmMonitoring)
        <div class="monitoring-table-caption"><span><i class="bi bi-list-check" aria-hidden="true"></i> Daftar tiket</span><small>Menampilkan {{ $complaints->firstItem() ?? 0 }}–{{ $complaints->lastItem() ?? 0 }} dari {{ number_format($complaints->total()) }} tiket</small></div>
    @endif
    @if($isVmMonitoring)
        @include('complaints.partials.vm-monitoring')
        <section class="panel p-4 mt-4" id="monitoring-3pl-input">
            <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                <div><h2 class="h5 mb-1">Tiket Input Mandiri 3PL</h2><p class="text-secondary mb-0">Daftar complaint yang dibuat langsung oleh akun vendor 3PL dan tersedia untuk monitoring serta review VM.</p></div>
                <span class="badge rounded-pill text-bg-primary">{{ number_format($threeplComplaints->total()) }} tiket</span>
            </div>
            <div class="table-responsive"><table class="table align-middle"><thead><tr><th>No. Tiket</th><th>Resi Wahana</th><th>3PL</th><th>Jenis Complaint</th><th>SLA</th><th>Update Terakhir</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
            @forelse($threeplComplaints as $ticket)
                <tr><td><a class="fw-semibold" href="{{ route('vm.complaints.review',$ticket) }}">{{ $ticket->ticket_no }}</a></td><td>{{ $ticket->waybill_no ?: '—' }}</td><td>{{ $ticket->threeplDetails?->vendor?->name ?: $ticket->resolvedVendor()?->name ?: '—' }}</td><td>{{ $ticket->threeplDetails?->issue_type ?: $ticket->category ?: '—' }}</td><td>@if($ticket->sla_deadline)<time data-sla-deadline="{{ $ticket->sla_deadline->toIso8601String() }}">{{ $ticket->sla_deadline->format('d/m/Y H:i') }}</time>@else - @endif</td><td>{{ $ticket->updated_at?->format('d/m/Y H:i') ?: '-' }}</td><td><span class="badge-status wcms-status--{{ \App\Models\Complaint::statusTone($ticket->statusForRole('vm')) }}">{{ $ticket->statusForRole('vm') }}</span></td><td><a class="btn btn-sm btn-outline-primary" href="{{ route('vm.complaints.review',$ticket) }}">Review</a></td></tr>
            @empty
                <tr><td colspan="8" class="text-center text-secondary py-4">Belum ada tiket yang diinput 3PL.</td></tr>
            @endforelse
            </tbody></table></div>{{ $threeplComplaints->links() }}
        </section>
    @endif

    @if($isVmTicketList)
        <section aria-labelledby="cs-vm-ticket-list-title">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
            <div>
                        <h2 id="cs-vm-ticket-list-title" class="h5 mb-1">Keluhan dari VM dan CS</h2>
                        <p class="text-secondary mb-0">Tiket yang dibuat oleh akun VM atau CS dan masuk ke antrean VM.</p>
            </div>
        </div>
        <div class="table-responsive vm-ticket-list-table-wrap">
                <table class="table align-middle vm-ticket-list-table vm-ticket-list-table--queue vm-ticket-list-table--standard">
                    <colgroup><col class="vm-ticket-col-waybill-3pl"><col class="vm-ticket-col-category"><col class="vm-ticket-col-source"><col class="vm-ticket-col-vendor"><col class="vm-ticket-col-status"><col class="vm-ticket-col-actions"></colgroup>
                    <thead><tr><th>Nomor Resi 3PL</th><th>Jenis Keluhan</th><th>Sumber</th><th>Nama 3PL</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
            @forelse($complaints as $complaint)
                @php
                    $listStatus=$complaint->statusForRole('vm');
                    $statusTone=\App\Models\Complaint::statusTone($listStatus);
                @endphp
                        <tr>
                            <td class="vm-ticket-list-waybill vm-ticket-list-waybill--3pl" data-label="Nomor Resi 3PL">
                                <a class="vm-ticket-list-ticket" href="{{ route('complaints.show',array_merge(['complaint'=>$complaint],request()->query())) }}" title="Buka {{ $complaint->ticket_no }}">{{ $complaint->third_party_waybill ?: '—' }}</a>
                                <small class="vm-ticket-list-ticket-ref">{{ $complaint->ticket_no }}</small>
                            </td>
                            <td data-label="Jenis Keluhan"><span class="vm-ticket-list-category">{{ $complaint->category ?: '—' }}</span></td>
                            <td data-label="Sumber"><span class="vm-ticket-source-badge vm-ticket-source-badge--{{ strtolower($complaint->inputSource()) }}">Input {{ $complaint->inputSource() }}</span></td>
                            <td data-label="Nama 3PL">{{ $complaint->resolvedVendor()?->name ?: $complaint->recommendedVendor?->name ?: 'Belum dipilih' }}</td>
                            <td data-label="Status"><span class="vm-ticket-list-status wcms-status--{{ $statusTone }}">{{ $listStatus }}</span></td>
                            <td class="vm-ticket-list-action-cell" data-label="Aksi"><div class="vm-ticket-card-actions">
                        @if(wcmsCanEditComplaint($complaint,auth()->user()))<a class="complaint-action-icon complaint-action-icon-edit" href="{{ route('complaints.edit',array_merge(['complaint'=>$complaint],request()->query())) }}" title="Edit data" aria-label="Edit tiket {{ $complaint->ticket_no }}"><i class="bi bi-pencil-square" aria-hidden="true"></i></a>@endif
                        @if(wcmsCanDeleteComplaint($complaint,auth()->user()))<form method="post" action="{{ route('complaints.destroy',$complaint) }}" data-wcms-confirm="Apakah Anda yakin ingin menghapus tiket {{ $complaint->ticket_no }}?" data-wcms-confirm-title="Konfirmasi hapus tiket" data-wcms-confirm-submit="Ya, Hapus">@csrf @method('DELETE')<button class="complaint-action-icon complaint-action-icon-delete" type="submit" title="Hapus tiket" aria-label="Hapus tiket {{ $complaint->ticket_no }}"><i class="bi bi-trash3" aria-hidden="true"></i></button></form>@endif
                        @if($complaint->source !== '3PL' && in_array($complaint->status,['New','Baru','Menunggu Verifikasi'],true) && $complaint->verified_by===null)
                            <a class="vm-ticket-action-button vm-ticket-action-button--verify" href="{{ route('complaints.show',array_merge(['complaint'=>$complaint],request()->query())) }}"><i class="bi bi-patch-check" aria-hidden="true"></i>Verifikasi</a>
                        @elseif($complaint->status==='Siap Assignment' && $complaint->verified_by!==null && !$complaint->assignments->isNotEmpty())
                            <a class="vm-ticket-action-button vm-ticket-action-button--assign" href="{{ route('complaints.show',array_merge(['complaint'=>$complaint],request()->query())) }}"><i class="bi bi-truck" aria-hidden="true"></i>Assign</a>
                        @endif
                    </div></td>
                </tr>
            @empty
                <tr><td colspan="6" class="text-center text-secondary py-5"><i class="bi bi-inbox me-2" aria-hidden="true"></i>Belum ada keluhan dari VM atau CS.</td></tr>
            @endforelse
                </tbody>
            </table>
        </div>
        <div class="vm-ticket-table-footer">
            <span class="vm-ticket-table-count">Menampilkan {{ $complaints->firstItem() ?? 0 }}–{{ $complaints->lastItem() ?? 0 }} dari {{ number_format($complaints->total()) }} tiket</span>
            <form method="get" class="vm-ticket-page-size">
                @foreach(request()->except(['page','per_page']) as $key=>$value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <label for="vm-page-size">Baris</label><select id="vm-page-size" name="per_page" onchange="this.form.submit()" aria-label="Jumlah data per halaman">@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected((int)$complaints->perPage()===$size)>{{ $size }}</option>@endforeach</select>
            </form>
            {{ $complaints->links() }}
        </div>
        </section>
        @if(false && $threeplComplaints)
            <section class="mt-4" aria-labelledby="threepl-ticket-list-title">
                <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
                    <div>
                        <h2 id="threepl-ticket-list-title" class="h5 mb-1">Tiket Inputan 3PL</h2>
                        <p class="text-secondary mb-0">Laporan kendala yang dibuat langsung oleh akun 3PL.</p>
                    </div>
                    <span class="badge rounded-pill text-bg-primary">{{ number_format($threeplComplaints->total()) }} tiket</span>
                </div>
                <form method="get" class="vm-threepl-ticket-filters mb-3" aria-label="Filter inputan keluhan 3PL">
                    <input type="hidden" name="per_page" value="{{ request('per_page', 10) }}">
                    <label><span>Cari laporan</span><input name="threepl_search" value="{{ request('threepl_search') }}" placeholder="Nomor tiket, resi, jenis, atau deskripsi"></label>
                    <label><span>Nama 3PL</span><select name="threepl_vendor_id"><option value="">Semua 3PL</option>@foreach($ticketListVendors as $vendor)<option value="{{ $vendor->id }}" @selected((string)request('threepl_vendor_id')===(string)$vendor->id)>{{ $vendor->name }}</option>@endforeach</select></label>
                    <label><span>Status</span><select name="threepl_status"><option value="">Semua status</option>@foreach(['New','Dalam Penanganan','Menunggu Follow-up Customer','Menunggu Informasi CS','Closed'] as $status)<option value="{{ $status }}" @selected(request('threepl_status')===$status)>{{ $status }}</option>@endforeach</select></label>
                    <label><span>Dari tanggal</span><input type="date" name="threepl_from" value="{{ request('threepl_from') }}"></label>
                    <label><span>Sampai tanggal</span><input type="date" name="threepl_to" value="{{ request('threepl_to') }}"></label>
                    <div class="vm-threepl-ticket-filter-actions"><button type="submit" class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Terapkan</button>@if(request()->hasAny(['threepl_search','threepl_vendor_id','threepl_status','threepl_from','threepl_to']))<a class="btn btn-light" href="{{ route('complaints.list', request()->except(['threepl_search','threepl_vendor_id','threepl_status','threepl_from','threepl_to','threepl_page'])) }}">Reset</a>@endif</div>
                </form>
                <div class="table-responsive vm-ticket-list-table-wrap">
                    <table class="table align-middle vm-ticket-list-table vm-ticket-list-table--queue vm-ticket-list-table--threepl">
                        <colgroup><col class="vm-ticket-col-index"><col class="vm-ticket-col-ticket"><col class="vm-ticket-col-vendor"><col class="vm-ticket-col-waybill"><col class="vm-ticket-col-waybill"><col class="vm-ticket-col-category"><col class="vm-ticket-col-description"><col class="vm-ticket-col-date"><col class="vm-ticket-col-status"><col class="vm-ticket-col-actions"></colgroup>
                        <thead><tr><th>No.</th><th>Nomor Tiket/Laporan</th><th>Nama 3PL</th><th>Nomor Resi Wahana</th><th>Nomor Resi 3PL</th><th>Jenis Kendala</th><th>Deskripsi Kendala</th><th>Tanggal Input</th><th>Update Terakhir</th><th>SLA</th><th>Status</th><th>Aksi</th></tr></thead>
                        <tbody>
                            @forelse($threeplComplaints as $complaint)
                                @php
                                    $threeplListStatus = $complaint->statusForRole('vm');
                                @endphp
                                <tr>
                                    <td class="vm-ticket-list-index">{{ $threeplComplaints->firstItem()+$loop->index }}</td>
                                    <td class="vm-ticket-list-ticket"><a href="{{ route('complaints.show', array_merge(['complaint'=>$complaint], request()->query())) }}">{{ $complaint->ticket_no }}</a><span class="vm-ticket-source-badge vm-ticket-source-badge--3pl">Input 3PL</span></td>
                                    <td>{{ $complaint->reportingVendor?->name ?: $complaint->vendor?->name ?: 'Belum tersedia' }}</td>
                                    <td class="vm-ticket-list-waybill">{{ $complaint->waybill_no ?: '—' }}</td>
                                    <td class="vm-ticket-list-waybill">{{ $complaint->third_party_waybill ?: '—' }}</td>
                                    <td><span class="vm-ticket-list-category">{{ $complaint->category ?: '—' }}</span></td>
                                    <td class="vm-ticket-list-description">{{ \Illuminate\Support\Str::limit($complaint->description, 150) }}</td>
                                    <td>{{ $complaint->updated_at?->format('d M Y, H:i') ?: '-' }}</td><td>@if($complaint->sla_deadline)<time data-sla-deadline="{{ $complaint->sla_deadline->toIso8601String() }}">{{ $complaint->sla_deadline->format('d M Y, H:i') }}</time>@else - @endif</td><td><span class="vm-ticket-list-status wcms-status--{{ \App\Models\Complaint::statusTone($threeplListStatus) }}">{{ $threeplListStatus }}</span></td>
                                    <td>{{ $complaint->created_at?->format('d M Y, H:i') ?: '—' }}</td>
                                    <td class="vm-ticket-list-action-cell"><a class="vm-ticket-action-button" href="{{ route('complaints.show', array_merge(['complaint'=>$complaint], request()->query())) }}"><i class="bi bi-eye" aria-hidden="true"></i>Review</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="12" class="text-center text-secondary py-5"><i class="bi bi-inbox me-2" aria-hidden="true"></i>Belum ada laporan kendala dari 3PL.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="vm-ticket-table-footer">
                    <span class="vm-ticket-table-count">Menampilkan {{ $threeplComplaints->firstItem() ?? 0 }}–{{ $threeplComplaints->lastItem() ?? 0 }} dari {{ number_format($threeplComplaints->total()) }} tiket</span>
                    {{ $threeplComplaints->links() }}
                </div>
            </section>
        @endif
        @if(false && isset($historyComplaints))
            <section class="mt-4" aria-labelledby="vm-history-title">
                <div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 id="vm-history-title" class="h5 mb-1">Riwayat Keluhan</h2><p class="text-secondary mb-0">Tiket CS/VM yang sudah selesai.</p></div><span class="badge rounded-pill text-bg-success">{{ number_format($historyComplaints->total()) }} tiket</span></div>
                <div class="table-responsive"><table class="table align-middle vm-ticket-list-table"><thead><tr><th>ID Tiket</th><th>Sumber</th><th>Jenis Keluhan</th><th>Status</th><th>Selesai</th></tr></thead><tbody>@forelse($historyComplaints as $ticket)<tr><td><a class="vm-ticket-list-ticket" href="{{ route('complaints.show',$ticket) }}">{{ $ticket->ticket_no }}</a></td><td>Input {{ $ticket->inputSource() }}</td><td>{{ $ticket->category ?: '-' }}</td><td><span class="badge text-bg-success">Selesai</span></td><td>{{ $ticket->closed_at?->format('d M Y, H:i') ?: '-' }}</td></tr>@empty<tr><td colspan="5" class="text-center text-secondary py-4">Belum ada riwayat keluhan.</td></tr>@endforelse</tbody></table></div>{{ $historyComplaints->links() }}
            </section>
        @endif
    @elseif($isCsMonitoring)
        <div class="table-responsive monitoring-table-wrap">
            <table class="table align-middle monitoring-table">
                <thead><tr><th>No. Tiket</th><th>No. Resi Wahana</th><th>No. Resi 3PL</th><th>Jenis Complaint</th><th>Tanggal Dibuat</th><th>Update Terakhir</th><th>SLA</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse($complaints as $complaint)
                        <tr>
                            <td class="fw-semibold"><a class="monitoring-ticket-link" href="{{ route('complaints.show',$complaint) }}">{{ $complaint->ticket_no }}</a>@if(in_array($complaint->status,['New','Baru','Menunggu Verifikasi'],true) && !$complaint->verified_by)<span class="badge rounded-pill text-bg-success ms-2">NEW</span>@endif</td>
                            <td>{{ $complaint->waybill_no ?: '—' }}</td>
                            <td>{{ $complaint->third_party_waybill ?: '—' }}</td>
                            <td>{{ $complaint->category ?: '—' }}</td>
                            <td>{{ $complaint->created_at?->format('d/m/Y H:i') ?: '—' }}</td>
                            <td>{{ $complaint->updated_at?->format('d/m/Y H:i') ?: '-' }}</td><td>@if($complaint->sla_deadline)<time data-sla-deadline="{{ $complaint->sla_deadline->toIso8601String() }}">{{ $complaint->sla_deadline->format('d/m/Y H:i') }}</time>@else - @endif</td>
                            <td><span class="badge-status wcms-status--{{ \App\Models\Complaint::statusTone($complaint->simpleStatusForRole('cs')) }}">{{ $complaint->simpleStatusForRole('cs') }}</span></td>
                            <td><div class="complaint-row-actions">
                                <a class="complaint-action-icon monitoring-action-button" href="{{ route('complaints.show',$complaint) }}" aria-label="Review tiket {{ $complaint->ticket_no }}" title="Review tiket"><i class="bi bi-eye" aria-hidden="true"></i></a>
                                @if(wcmsCanEditComplaint($complaint,auth()->user()))<a class="complaint-action-icon complaint-action-icon-edit monitoring-action-button" href="{{ route('complaints.edit',$complaint) }}" aria-label="Edit tiket {{ $complaint->ticket_no }}" title="Edit"><i class="bi bi-pencil-square" aria-hidden="true"></i></a>@endif
                                @if(wcmsCanDeleteComplaint($complaint,auth()->user()))<form method="post" action="{{ route('complaints.destroy',$complaint) }}" data-wcms-confirm="Hapus tiket {{ $complaint->ticket_no }}?" data-wcms-confirm-title="Konfirmasi hapus" data-wcms-confirm-submit="Ya, Hapus">@csrf @method('DELETE')<button class="complaint-action-icon complaint-action-icon-delete monitoring-action-button" type="submit" aria-label="Hapus tiket {{ $complaint->ticket_no }}" title="Hapus"><i class="bi bi-trash3" aria-hidden="true"></i></button></form>@endif
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-secondary py-4">Belum ada complaint untuk ditampilkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $complaints->links() }}
    @elseif(!$isVmMonitoring)
    <div @class(['table-responsive', 'monitoring-table-wrap' => $isMonitoring])><table @class(['table align-middle', 'monitoring-table' => $isMonitoring])>
        <thead><tr><th>Tiket</th><th>Resi Wahana</th><th>Resi 3PL</th><th>Sumber</th><th>Diinput Oleh</th><th>PIC</th><th>Prioritas</th>
            @if($showVendor)<th>Vendor 3PL</th>@endif
            <th>Status</th><th>Update Terakhir</th><th>SLA</th><th @class(['monitoring-actions-heading' => $isMonitoring])>Aksi</th></tr></thead>
        <tbody>@forelse($complaints as $complaint)<tr>
            <td class="fw-semibold"><a @class(['monitoring-ticket-link' => $isMonitoring || $isCsFollowupList]) href="{{ route('complaints.show',$complaint) }}">{{ $complaint->ticket_no }}</a></td><td>{{ $complaint->waybill_no ?: '-' }}</td><td>{{ $complaint->third_party_waybill ?: '-' }}</td><td><span @class(['monitoring-source-badge' => $isMonitoring])>Input {{ $complaint->inputSource() }}</span></td><td><span class="complaint-creator-chip"><i class="bi bi-person-circle" aria-hidden="true"></i>{{ $complaint->creator?->name ?: 'Pengguna tidak tersedia' }}</span></td><td>{{ $complaint->picUser?->name ?: ($complaint->pic ?: '-') }}</td>
            <td><span @class(['priority-badge', 'monitoring-priority' => $isMonitoring, 'priority-'.strtolower($complaint->priority ?: 'none')])>{{ $complaint->priority ?: '-' }}</span></td>
            @if($showVendor)
                <td>
                    @if($complaint->resolvedVendor())
                        @php
                            $resolvedVendor = $complaint->resolvedVendor();
                            $vendorKey = strtoupper(preg_replace('/[^A-Z0-9]/', '', $resolvedVendor->code.' '.$resolvedVendor->name));
                            $vendorStyle = str_contains($vendorKey, 'JNE') ? 'jne' : (str_contains($vendorKey, 'IDX') ? 'id-express' : 'default');
                        @endphp
                        <div class="d-flex align-items-center gap-2 monitoring-vendor monitoring-vendor--{{ $vendorStyle }}">
                            @if($resolvedVendor->logoUrl())
                                <img src="{{ $resolvedVendor->logoUrl() }}" alt="Logo {{ $resolvedVendor->name }}" onerror="this.hidden=true;this.nextElementSibling.hidden=false"><span class="wcms-vendor-logo-placeholder" hidden>{{ $resolvedVendor->name }}</span>
                            @else
                                <span class="wcms-vendor-logo-placeholder">{{ $resolvedVendor->name }}</span>
                            @endif
                            <span class="fw-semibold">{{ $resolvedVendor->name }}</span>
                        </div>
                    @else
                        <span class="text-secondary">Belum dipilih</span>
                    @endif
                </td>
            @endif
            <td><span @class(['badge-status', 'wcms-status--'.\App\Models\Complaint::statusTone($complaint->statusForRole()), 'complaint-status-pill' => auth()->user()->role==='cs', 'complaint-status-pill--pending' => auth()->user()->role==='cs' && $complaint->status==='Menunggu Verifikasi', 'complaint-status-pill--revision' => auth()->user()->role==='cs' && $complaint->status==='Perlu Revisi Data', 'complaint-status-pill--active' => auth()->user()->role==='cs' && in_array($complaint->status,['Siap Assignment','Dalam Penanganan','Diajukan untuk Review VM','Perlu Revisi','Revisi Penanganan']), 'complaint-status-pill--followup' => auth()->user()->role==='cs' && in_array($complaint->status,['Menunggu Follow-up Customer','Siap Ditutup']), 'complaint-status-pill--closed' => auth()->user()->role==='cs' && $complaint->status==='Closed', 'complaint-status-pill--rejected' => auth()->user()->role==='cs' && $complaint->status==='Rejected', 'monitoring-status-badge' => $isMonitoring, 'monitoring-status-pending' => $isMonitoring && $complaint->status==='Menunggu Verifikasi', 'monitoring-status-revision' => $isMonitoring && in_array($complaint->status,['Perlu Revisi Data','Perlu Revisi','Revisi Penanganan']), 'monitoring-status-active' => $isMonitoring && in_array($complaint->status,['Siap Assignment','Dalam Penanganan','Diajukan untuk Review VM']), 'monitoring-status-followup' => $isMonitoring && in_array($complaint->status,['Menunggu Follow-up Customer','Siap Ditutup']), 'monitoring-status-closed' => $isMonitoring && $complaint->status==='Closed', 'monitoring-status-rejected' => $isMonitoring && $complaint->status==='Rejected'])>{{ $complaint->statusForRole() }}</span></td>
            <td>{{ $complaint->updated_at?->format('d/m/Y H:i') ?: '-' }}</td><td @class(['monitoring-sla-cell' => $useMonitoringSlaTypography])>@if(!$complaint->sla_deadline)<span @class(['text-secondary', 'monitoring-sla-deadline' => $useMonitoringSlaTypography])>{{ $isMonitoring ? 'Belum ada deadline' : 'Belum dimulai' }}</span>
                @elseif($showCountdown)
                    @php
                        $remainingSeconds=(int)now()->diffInSeconds($complaint->sla_deadline,false);
                        $absoluteSeconds=abs($remainingSeconds); $days=intdiv($absoluteSeconds,86400); $hours=intdiv($absoluteSeconds%86400,3600); $minutes=intdiv($absoluteSeconds%3600,60); $parts=[];
                        if($days>0)$parts[]=$days.' hari'; if($hours>0||$days>0)$parts[]=$hours.' jam'; if($days===0)$parts[]=$minutes.' menit'; $countdown=implode(' ',$parts);
                    @endphp
                    @if($remainingSeconds>=0)<div @class(['fw-bold text-success', 'monitoring-sla-good' => $isMonitoring, 'monitoring-sla-state' => $isMonitoring])><i class="bi bi-clock me-1"></i>{{ $countdown }} tersisa</div>
                    @else<div @class(['fw-bold text-danger', 'monitoring-sla-late' => $isMonitoring, 'monitoring-sla-state' => $isMonitoring])><i class="bi bi-exclamation-triangle me-1"></i>Overdue · {{ $countdown }}</div>@endif
                    <small @class(['text-secondary', 'monitoring-sla-deadline' => $isMonitoring])>{{ $isMonitoring ? 'Batas ' : 'Deadline ' }}{{ $complaint->sla_deadline->format('d/m/Y H:i') }}</small>
                @else<span @class(['monitoring-sla-deadline' => $useMonitoringSlaTypography])>{{ $complaint->sla_deadline->format('d/m/Y H:i') }}</span>@endif
            </td>
            <td @class(['monitoring-actions-cell' => $isMonitoring])>
                @if($isVmVerificationQueue)
                    @if(wcmsCanEditComplaint($complaint,auth()->user()))
                        <a class="complaint-action-icon complaint-action-icon-edit" href="{{ route('complaints.edit',$complaint) }}" aria-label="Edit data tiket {{ $complaint->ticket_no }}" title="Edit data">
                            <i class="bi bi-pencil-square" aria-hidden="true"></i>
                        </a>
                    @endif
                    @if(wcmsCanDeleteComplaint($complaint,auth()->user()))
                        <form method="post" action="{{ route('complaints.destroy',$complaint) }}" data-wcms-confirm="Hapus tiket {{ $complaint->ticket_no }} secara permanen?" data-wcms-confirm-title="Konfirmasi hapus tiket" data-wcms-confirm-submit="Ya, Hapus">
                            @csrf
                            @method('DELETE')
                            <button class="complaint-action-icon complaint-action-icon-delete" type="submit" aria-label="Hapus tiket {{ $complaint->ticket_no }}" title="Hapus tiket">
                                <i class="bi bi-trash3" aria-hidden="true"></i>
                            </button>
                        </form>
                    @endif
                    <a class="btn btn-success btn-sm vm-verify-action" href="{{ route('complaints.show',$complaint) }}">
                        <i class="bi bi-check2-circle" aria-hidden="true"></i>
                        {{ in_array($complaint->status, ['New','Baru','Menunggu Verifikasi'], true) ? 'Verifikasi' : 'Assign ke 3PL' }}
                    </a>
                @else
                <div @class(['complaint-row-actions', 'monitoring-actions' => $isMonitoring])>
                    @if($isCsFollowupList)
                        <a class="btn btn-primary btn-sm" href="{{ route('complaints.show',$complaint) }}">
                            <i class="bi bi-telephone me-1" aria-hidden="true"></i>Follow Up
                        </a>
                    @else
                        <a class="complaint-action-icon{{ $isMonitoring ? ' monitoring-action-button' : '' }}" href="{{ route('complaints.show',$complaint) }}" aria-label="Review tiket {{ $complaint->ticket_no }}" title="Review tiket">
                            <i class="bi bi-eye" aria-hidden="true"></i>
                        </a>
                    @endif
                    @if(!$isVmWorkflowPage && wcmsCanEditComplaint($complaint,auth()->user()))
                        <a class="complaint-action-icon complaint-action-icon-edit{{ $isMonitoring ? ' monitoring-action-button' : '' }}" href="{{ route('complaints.edit',$complaint) }}" aria-label="Edit data tiket {{ $complaint->ticket_no }}" title="Edit data">
                            <i class="bi bi-pencil-square" aria-hidden="true"></i>
                        </a>
                        @if(wcmsCanDeleteComplaint($complaint,auth()->user()))
                        <form method="post" action="{{ route('complaints.destroy',$complaint) }}" data-wcms-confirm="Hapus tiket {{ $complaint->ticket_no }} secara permanen beserta riwayat dan data terkait? Tindakan ini tidak dapat dibatalkan." data-wcms-confirm-title="Hapus tiket permanen" data-wcms-confirm-submit="Ya, Hapus Permanen">
                            @csrf
                            @method('DELETE')
                            <button class="complaint-action-icon complaint-action-icon-delete{{ $isMonitoring ? ' monitoring-action-button' : '' }}" type="submit" aria-label="Hapus permanen tiket {{ $complaint->ticket_no }}" title="Hapus permanen">
                                <i class="bi bi-trash3" aria-hidden="true"></i>
                            </button>
                        </form>
                        @endif
                    @endif
                </div>
                @endif
            </td>
        </tr>@empty<tr><td colspan="{{ ($showVendor ? 11 : 10) + ($isVmVerificationQueue ? 1 : 0) }}" class="text-center py-5 text-secondary">Belum ada data.</td></tr>@endforelse</tbody>
    </table></div>
    @if($isCsTicketList)
        <div class="cs-ticket-pagination">{{ $complaints->links() }}</div>
    @else
        {{ $complaints->links() }}
    @endif
    @endif
</div>
@if($isCsMonitoring && isset($threeplComplaints))
    <div class="panel p-4 mt-4" id="kendala-3pl">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-3">
            <div><h2 class="h5 mb-1">Tiket dari 3PL</h2><p class="text-secondary mb-0">Semua tiket yang diinput 3PL untuk ditindaklanjuti CS.</p></div>
            <span class="badge rounded-pill text-bg-primary">{{ number_format($threeplComplaints->total()) }} tiket</span>
        </div>
        <div class="table-responsive"><table class="table align-middle">
            <thead><tr><th>ID Tiket</th><th>3PL</th><th>Jenis Kendala</th><th>Respons Terakhir</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>@forelse($threeplComplaints as $ticket)
                @php($latestResponse=$ticket->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('created_at')->first())
                <tr><td><a href="{{ route('complaints.show',$ticket) }}" class="fw-semibold">{{ $ticket->ticket_no }}</a></td><td>{{ $ticket->resolvedVendor()?->name ?: '-' }}</td><td>{{ $ticket->category ?: '-' }}</td><td>{{ \Illuminate\Support\Str::limit($latestResponse?->result ?: $ticket->description, 100) }}</td><td><span class="badge-status wcms-status--{{ \App\Models\Complaint::statusTone($ticket->statusForRole('cs')) }}">{{ $ticket->statusForRole('cs') }}</span></td><td><a class="complaint-action-icon" href="{{ route('complaints.show',$ticket) }}" title="Lihat kendala" aria-label="Lihat kendala {{ $ticket->ticket_no }}"><i class="bi bi-eye" aria-hidden="true"></i></a></td></tr>
            @empty<tr><td colspan="6" class="text-center text-secondary py-4">Belum ada kendala 3PL.</td></tr>@endforelse</tbody>
        </table></div>{{ $threeplComplaints->links() }}
    </div>
    @if(false)<div class="panel p-4 mt-4" id="riwayat-keluhan">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 class="h5 mb-1">Riwayat Keluhan</h2><p class="text-secondary mb-0">Tiket yang sudah selesai dan tetap terhubung dengan ID tiket asal.</p></div><span class="badge rounded-pill text-bg-success">{{ number_format($historyComplaints->total()) }} tiket</span></div>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>ID Tiket</th><th>Sumber</th><th>Keluhan</th><th>Respons / Catatan</th><th>Selesai</th></tr></thead><tbody>@forelse($historyComplaints as $ticket)
            @php($latestResponse=$ticket->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('created_at')->first())
            <tr><td><a href="{{ route('complaints.show',$ticket) }}" class="fw-semibold">{{ $ticket->ticket_no }}</a></td><td>CS/VM</td><td>{{ $ticket->category ?: '-' }}</td><td>{{ \Illuminate\Support\Str::limit($latestResponse?->result ?: $ticket->review_note ?: $ticket->follow_up_result ?: $ticket->description, 100) }}</td><td>{{ $ticket->closed_at?->format('d M Y, H:i') ?: '-' }}</td></tr>
        @empty<tr><td colspan="5" class="text-center text-secondary py-4">Belum ada riwayat keluhan.</td></tr>@endforelse</tbody></table></div>{{ $historyComplaints->links() }}
    </div>@endif
    @if(false)<div class="panel p-4 mt-4" id="riwayat-kendala">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 class="h5 mb-1">Riwayat Kendala</h2><p class="text-secondary mb-0">Kendala 3PL yang sudah dijawab CS.</p></div><span class="badge rounded-pill text-bg-success">{{ number_format($historyThreeplComplaints->total()) }} tiket</span></div>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>ID Tiket</th><th>3PL</th><th>Respons CS</th><th>Status</th><th>Selesai</th></tr></thead><tbody>@forelse($historyThreeplComplaints as $ticket)
            @php($latestResponse=$ticket->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('created_at')->first())
            <tr><td><a href="{{ route('complaints.show',$ticket) }}" class="fw-semibold">{{ $ticket->ticket_no }}</a></td><td>{{ $ticket->reportingVendor?->name ?: $ticket->vendor?->name ?: '-' }}</td><td>{{ \Illuminate\Support\Str::limit($latestResponse?->result ?: $ticket->follow_up_result ?: '-', 120) }}</td><td><span class="badge text-bg-success">Selesai</span></td><td>{{ $ticket->closed_at?->format('d M Y, H:i') ?: '-' }}</td></tr>
        @empty<tr><td colspan="5" class="text-center text-secondary py-4">Belum ada riwayat kendala 3PL.</td></tr>@endforelse</tbody></table></div>{{ $historyThreeplComplaints->links() }}
    </div>@endif
@endif
@if(false && $isVmMonitoring && isset($historyThreeplComplaints))
    <div class="panel p-4 mt-4" id="riwayat-kendala-3pl">
        <div class="d-flex align-items-center justify-content-between gap-3 mb-3"><div><h2 class="h5 mb-1">Riwayat Kendala dari 3PL</h2><p class="text-secondary mb-0">Detail tiket 3PL yang telah diselesaikan CS.</p></div><span class="badge rounded-pill text-bg-success">{{ number_format($historyThreeplComplaints->total()) }} tiket</span></div>
        <div class="table-responsive"><table class="table align-middle"><thead><tr><th>ID Tiket</th><th>3PL</th><th>Jenis Kendala</th><th>Respons CS / Riwayat</th><th>Status</th><th>Selesai</th></tr></thead><tbody>@forelse($historyThreeplComplaints as $ticket)
            @php($latestResponse=$ticket->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('created_at')->first())
            <tr><td><a href="{{ route('complaints.show',$ticket) }}" class="fw-semibold">{{ $ticket->ticket_no }}</a></td><td>{{ $ticket->reportingVendor?->name ?: $ticket->vendor?->name ?: '-' }}</td><td>{{ $ticket->category ?: '-' }}</td><td>{{ $latestResponse?->result ?: $ticket->follow_up_result ?: $ticket->description }} @if($latestResponse?->customer_address) · {{ $latestResponse->customer_address }} @endif @if($latestResponse?->customer_phone) · {{ $latestResponse->customer_phone }} @endif</td><td><span class="badge text-bg-success">Completed</span></td><td>{{ $ticket->closed_at?->format('d M Y, H:i') ?: '-' }}</td></tr>
        @empty<tr><td colspan="5" class="text-center text-secondary py-4">Belum ada riwayat kendala 3PL.</td></tr>@endforelse</tbody></table></div>{{ $historyThreeplComplaints->links() }}
    </div>
@endif
@endsection

