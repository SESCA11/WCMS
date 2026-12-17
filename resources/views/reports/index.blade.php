@extends('layout')

@section('content')
<div class="wcms-report-page">
    @if(session('info'))<div class="alert alert-info" role="status">{{ session('info') }}</div>@endif
    <div class="wcms-report-heading">
        <div>
            <x-ui.page-heading eyebrow="DATA & ANALITIK" title="Riwayat Keluhan" description="Daftar keluhan berstatus Closed yang difilter berdasarkan periode tanggal selesai." />
        </div>
    </div>

    <div class="wcms-report-summary">
        <article class="wcms-report-stat wcms-report-stat--blue">
            <span><i class="bi bi-ticket-perforated" aria-hidden="true"></i></span>
            <div><small>Total Kasus Ditutup</small><strong>{{ number_format($summary['total']) }}</strong></div>
        </article>
        <article class="wcms-report-stat wcms-report-stat--amber">
            <span><i class="bi bi-calendar-day" aria-hidden="true"></i></span>
            <div><small>Ditutup Hari Ini</small><strong>{{ number_format($summary['today']) }}</strong></div>
        </article>
        <article class="wcms-report-stat wcms-report-stat--green">
            <span><i class="bi bi-calendar-check" aria-hidden="true"></i></span>
            <div><small>Ditutup Bulan Ini</small><strong>{{ number_format($summary['month']) }}</strong></div>
        </article>
        <article class="wcms-report-stat wcms-report-stat--blue">
            <span><i class="bi bi-clock-history" aria-hidden="true"></i></span>
            <div><small>Ditutup 30 Hari</small><strong>{{ number_format($summary['recent']) }}</strong></div>
        </article>
    </div>

    @if(auth()->user()->role === 'vm')
        <section class="wcms-vendor-performance" aria-labelledby="vendor-performance-title">
            <div class="wcms-vendor-performance-heading"><div><span class="eyebrow">KPI VENDOR BERDASARKAN DATA AKTUAL</span><h2 id="vendor-performance-title">Kinerja 3PL</h2><p>Penyelesaian dan SLA dihitung dari tiket yang ditugaskan pada setiap vendor.</p></div><i class="bi bi-bar-chart-line" aria-hidden="true"></i></div>
            <div class="table-responsive">
                <table class="table align-middle wcms-vendor-performance-table">
                    <thead><tr><th>Vendor</th><th>Complaint</th><th>Selesai</th><th>Tingkat Selesai</th><th>Rata-rata Penanganan</th><th>Revisi</th><th>Melewati SLA</th></tr></thead>
                    <tbody>
                        @forelse($vendorPerformance as $metric)
                            <tr><td><strong>{{ $metric['vendor']->name }}</strong></td><td>{{ number_format($metric['assigned']) }}</td><td>{{ number_format($metric['closed']) }}</td><td>{{ number_format($metric['resolution_rate'], 1) }}%</td><td>{{ $metric['average_handling_hours'] === null ? 'Belum ada data selesai' : number_format($metric['average_handling_hours'], 1).' jam' }}</td><td>{{ number_format($metric['revisions']) }}</td><td><strong>{{ number_format($metric['overdue_rate'], 1) }}%</strong><small>{{ number_format($metric['overdue']) }} tiket</small></td></tr>
                        @empty
                            <tr><td colspan="7" class="text-secondary">Belum ada data vendor.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <small class="wcms-vendor-performance-note">Rata-rata waktu dihitung dari assignment pertama vendor sampai tiket ditutup. Tiket belum ditutup dihitung terlambat jika tenggat SLA sudah lewat.</small>
        </section>
    @endif

    <section class="wcms-report-panel">
        <div class="wcms-report-panel-heading">
            <div>
                <h2>Daftar Riwayat Keluhan</h2>
                <p>{{ number_format($complaints->total()) }} kasus ditutup sesuai pencarian.</p>
            </div>
        </div>

        <form class="wcms-report-filters" method="get" action="{{ route('reports.index') }}">
            <label class="wcms-report-search">
                <i class="bi bi-search" aria-hidden="true"></i>
                <span class="visually-hidden">Cari tiket, resi, atau kategori</span>
                <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari tiket, resi, kategori...">
            </label>
            <label class="wcms-report-status"><span class="visually-hidden">Bulan selesai</span><select name="month"><option value="">Semua bulan</option>@foreach([1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'] as $monthNumber=>$monthName)<option value="{{ $monthNumber }}" @selected((string)($filters['month'] ?? '')===(string)$monthNumber)>{{ $monthName }}</option>@endforeach</select></label>
            <label class="wcms-report-status"><span class="visually-hidden">Tahun selesai</span><select name="year"><option value="">Semua tahun</option>@foreach($years as $year)<option value="{{ $year }}" @selected((string)($filters['year'] ?? '')===(string)$year)>{{ $year }}</option>@endforeach</select></label>
            <div @class(['wcms-report-filter-actions', 'wcms-report-filter-actions--export' => in_array(auth()->user()->role, ['vm', '3pl'], true)])>
                <button class="wcms-report-apply" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Terapkan</button>
                @if(filled($filters['search'] ?? null) || filled($filters['month'] ?? null) || filled($filters['year'] ?? null))
                    <a class="wcms-report-reset" href="{{ route('reports.index') }}">Reset filter</a>
                @endif
                @if(in_array(auth()->user()->role, ['vm', '3pl'], true) && $complaints->total() > 0)
                    <button class="wcms-report-export" type="submit" formaction="{{ route('reports.xlsx') }}" formmethod="get" title="Unduh seluruh tiket selesai yang cocok dengan filter, bukan hanya halaman ini.">
                        <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>
                        <span>Unduh semua tiket selesai</span>
                    </button>
                @elseif(in_array(auth()->user()->role, ['vm', '3pl'], true))
                    <span class="wcms-report-export wcms-report-export--disabled" aria-disabled="true" title="Tidak ada tiket selesai pada filter ini.">
                        <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i><span>Unduh semua tiket selesai</span>
                    </span>
                @endif
            </div>
        </form>

        <div class="table-responsive wcms-report-table-wrap">
            <table class="table align-middle wcms-report-table">
                <thead>
                    <tr>
                        <th>No. Ticket</th>
                        <th>No. Resi Wahana</th>
                        <th>Jenis Komplain</th>
                        @if(auth()->user()->role === 'cs')<th>Sumber Follow Up</th><th>Hasil Follow Up</th><th>Bukti Follow Up</th><th>Tanggal Penanganan</th>@endif
                        <th>Prioritas</th>
                        @if(auth()->user()->role === 'vm')<th>Vendor 3PL</th>@endif
                        <th>Status</th>
                        <th>Tanggal Masuk</th>
                        <th>Deadline SLA</th>
                        <th>Update Terakhir</th>
                        <th>Tanggal Selesai</th>
                        <th>Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($complaints as $complaint)
                        @php($latestFollowup=$complaint->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('contacted_at')->first())
                        @php($followupRoot=$latestFollowup?->parent ?: $complaint->followUps->whereNull('parent_follow_up_id')->sortByDesc('created_at')->first())
                        <tr>
                            <td class="wcms-report-ticket">{{ $complaint->ticket_no }}</td>
                            <td>{{ $complaint->waybill_no ?: '-' }}</td>
                            <td>{{ $complaint->category }}</td>
                            @if(auth()->user()->role === 'cs')<td><span class="badge text-bg-info">{{ $followupRoot?->follow_up_source ?: '-' }}</span></td><td class="text-break">{{ $latestFollowup?->result ?: $complaint->follow_up_result ?: '-' }}</td><td>@if($complaint->evidences->isNotEmpty())<a class="wcms-report-evidence-link" href="{{ route('evidence.preview',$complaint->evidences->sortByDesc('created_at')->first()) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip" aria-hidden="true"></i>Lihat bukti</a>@else-@endif</td><td>{{ ($latestFollowup?->contacted_at ?: $complaint->closed_at ?: $complaint->updated_at)?->format('d M Y, H:i') ?: '-' }}</td>@endif
                            <td><span class="wcms-report-priority">{{ $complaint->priority ?: 'Normal' }}</span></td>
                            @if(auth()->user()->role === 'vm')<td>{{ $complaint->vendor?->name ?: 'Belum ditentukan' }}</td>@endif
                            <td><span class="wcms-report-status-badge wcms-status--closed">Selesai</span></td>
                            <td>{{ $complaint->created_at?->format('d M Y, H:i') ?? '-' }}</td>
                            <td>
                                @if($complaint->sla_deadline)
                                    <span class="wcms-report-deadline {{ $complaint->sla_deadline->isPast() && !in_array($complaint->status,['Closed','Rejected'],true) ? 'is-late' : '' }}">
                                        {{ $complaint->sla_deadline->format('d M Y, H:i') }}
                                    </span>
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $complaint->updated_at?->format('d M Y, H:i') ?? '-' }}</td><td>{{ ($complaint->closed_at ?? $complaint->updated_at)?->format('d M Y, H:i') ?? '-' }}</td>
                            <td><div class="wcms-report-row-actions"><a class="wcms-report-detail wcms-report-detail--label" href="{{ route('complaints.show', $complaint) }}" aria-label="Detail {{ $complaint->ticket_no }}"><i class="bi bi-eye" aria-hidden="true"></i><span>Detail</span></a>@if(auth()->user()->role === 'vm')<form method="POST" action="{{ route('complaints.reopen', $complaint) }}" data-wcms-confirm="Buka kembali tiket {{ $complaint->ticket_no }}? Riwayat penutupan tetap tersimpan." data-wcms-confirm-title="Buka kembali tiket" data-wcms-confirm-submit="Ya, Buka Kembali">@csrf<input type="hidden" name="reason" value="Tiket dibuka kembali dari Riwayat Keluhan."><button class="wcms-report-detail wcms-report-detail--reopen" type="submit" aria-label="Buka kembali {{ $complaint->ticket_no }}"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Reopen</span></button></form>@endif</div></td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ auth()->user()->role === 'vm' ? 11 : (auth()->user()->role === 'cs' ? 14 : 10) }}">
                            <div class="wcms-report-empty"><i class="bi bi-inbox" aria-hidden="true"></i><strong>Tidak ada complaint Final/Closed</strong><span>Tidak ada data final untuk filter pencarian dan periode ini. Tidak ada data untuk diunduh.</span></div>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($complaints->hasPages())
            <div class="wcms-report-pagination">{{ $complaints->links() }}</div>
        @endif
    </section>
    <section class="wcms-report-panel mt-4" aria-labelledby="threepl-history-title">
        <div class="wcms-report-panel-heading"><div><h2 id="threepl-history-title">Riwayat Keluhan 3PL</h2><p>{{ number_format($threeplHistoryComplaints->total()) }} tiket yang diinput oleh 3PL.</p></div></div>
        <div class="table-responsive wcms-report-table-wrap"><table class="table align-middle wcms-report-table">
            <thead><tr><th>No. Ticket</th><th>No. Resi Wahana</th><th>3PL</th><th>Jenis Komplain</th>@if(auth()->user()->role === 'cs')<th>Sumber Follow Up</th><th>Hasil Follow Up</th><th>Bukti Follow Up</th><th>Tanggal Penanganan</th>@endif<th>Status</th><th>Update Terakhir</th><th>Tanggal Selesai</th><th>Detail</th></tr></thead>
            <tbody>@forelse($threeplHistoryComplaints as $complaint)
                @php($latestFollowup=$complaint->followUps->whereNotNull('parent_follow_up_id')->sortByDesc('contacted_at')->first())
                @php($followupRoot=$latestFollowup?->parent ?: $complaint->followUps->whereNull('parent_follow_up_id')->sortByDesc('created_at')->first())
                <tr><td class="wcms-report-ticket">{{ $complaint->ticket_no }}</td><td>{{ $complaint->waybill_no ?: '-' }}</td><td>{{ $complaint->reportingVendor?->name ?: $complaint->vendor?->name ?: $complaint->creator?->vendor?->name ?: '-' }}</td><td>{{ $complaint->category ?: '-' }}</td>@if(auth()->user()->role === 'cs')<td><span class="badge text-bg-info">{{ $followupRoot?->follow_up_source ?: '-' }}</span></td><td class="text-break">{{ $latestFollowup?->result ?: $complaint->follow_up_result ?: '-' }}</td><td>@if($complaint->evidences->isNotEmpty())<a class="wcms-report-evidence-link" href="{{ route('evidence.preview',$complaint->evidences->sortByDesc('created_at')->first()) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip" aria-hidden="true"></i>Lihat bukti</a>@else-@endif</td><td>{{ ($latestFollowup?->contacted_at ?: $complaint->closed_at ?: $complaint->updated_at)?->format('d M Y, H:i') ?: '-' }}</td>@endif<td><span class="wcms-report-status-badge wcms-status--closed">Selesai</span></td><td>{{ $complaint->updated_at?->format('d M Y, H:i') ?? '-' }}</td><td>{{ ($complaint->closed_at ?? $complaint->updated_at)?->format('d M Y, H:i') ?? '-' }}</td><td><div class="wcms-report-row-actions"><a class="wcms-report-detail wcms-report-detail--label" href="{{ route('complaints.show', $complaint) }}" aria-label="Detail {{ $complaint->ticket_no }}"><i class="bi bi-eye" aria-hidden="true"></i><span>Detail</span></a>@if(auth()->user()->role === 'vm')<form method="POST" action="{{ route('complaints.reopen', $complaint) }}" data-wcms-confirm="Buka kembali tiket {{ $complaint->ticket_no }}? Riwayat penutupan tetap tersimpan." data-wcms-confirm-title="Buka kembali tiket" data-wcms-confirm-submit="Ya, Buka Kembali">@csrf<input type="hidden" name="reason" value="Tiket dibuka kembali dari Riwayat Keluhan."><button class="wcms-report-detail wcms-report-detail--reopen" type="submit" aria-label="Buka kembali {{ $complaint->ticket_no }}"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Reopen</span></button></form>@endif</div></td></tr>
            @empty<tr><td colspan="{{ auth()->user()->role === 'cs' ? 12 : 8 }}"><div class="wcms-report-empty"><i class="bi bi-inbox" aria-hidden="true"></i><strong>Belum ada riwayat keluhan 3PL</strong></div></td></tr>@endforelse</tbody>
        </table></div>
        @if($threeplHistoryComplaints->hasPages())<div class="wcms-report-pagination">{{ $threeplHistoryComplaints->links() }}</div>@endif
    </section>
</div>
@endsection
