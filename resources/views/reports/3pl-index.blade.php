@extends('layout')

@section('content')
<section class="pl-complaint-page pl-history-page">
    @php
        $avgSeconds = (int) ($summary['avg_resolution_seconds'] ?? 0);
        $avgDays = intdiv($avgSeconds, 86400);
        $avgHours = intdiv($avgSeconds % 86400, 3600);
        $avgMinutes = intdiv($avgSeconds % 3600, 60);
        $avgResolutionLabel = $avgSeconds > 0 ? trim(($avgDays ? $avgDays.' hari ' : '').($avgHours ? $avgHours.' jam ' : '').($avgMinutes.' menit')) : 'Belum tersedia';
    @endphp
    <header class="pl-complaint-heading">
        <div>
            <x-ui.page-heading eyebrow="RIWAYAT OPERASIONAL · MITRA 3PL" title="Riwayat Keluhan" description="Pantau seluruh keluhan yang telah diselesaikan dan lihat kembali riwayat penanganan vendor Anda." />
        </div>
        <div class="pl-complaint-header-actions">
            @if($complaints->total() > 0)
                <a class="wcms-3pl-history-export" href="{{ route('reports.xlsx', request()->query()) }}"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i><span>Download Excel</span></a>
            @else
                <span class="wcms-3pl-history-export" aria-disabled="true" title="Belum ada data untuk diunduh"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i><span>Download Excel</span></span>
            @endif
            <div class="pl-vendor-chip"><span class="pl-vendor-chip-icon"><i class="bi bi-building" aria-hidden="true"></i></span><span><small>VENDOR AKTIF</small><strong>{{ auth()->user()->vendor?->name ?: 'Vendor 3PL' }}</strong></span></div>
        </div>
    </header>

    <section class="pl-history-hero-meta" aria-label="Ringkasan riwayat vendor">
        <div class="pl-history-hero-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></div>
        <div><span class="pl-history-hero-kicker">ARSIP PENANGANAN</span><strong>Riwayat vendor tersimpan aman</strong><small>Data hanya menampilkan complaint yang terhubung dengan vendor Anda.</small></div>
        <span class="pl-history-archive-badge"><i class="bi bi-check2-circle" aria-hidden="true"></i>Final Closed</span>
    </section>

    <section class="pl-history-summary" aria-label="Ringkasan statistik riwayat">
        <article><span class="pl-history-summary-icon pl-history-summary-icon--blue"><i class="bi bi-archive" aria-hidden="true"></i></span><div><small>Total Riwayat Complaint</small><strong>{{ number_format($summary['total'] ?? 0) }}</strong><span>Seluruh tiket vendor</span></div></article>
        <article><span class="pl-history-summary-icon pl-history-summary-icon--green"><i class="bi bi-check2-circle" aria-hidden="true"></i></span><div><small>Selesai</small><strong>{{ number_format($summary['closed'] ?? 0) }}</strong><span>Status final closed</span></div></article>
        <article><span class="pl-history-summary-icon pl-history-summary-icon--yellow"><i class="bi bi-calendar-check" aria-hidden="true"></i></span><div><small>Selesai Bulan Ini</small><strong>{{ number_format($summary['month'] ?? 0) }}</strong><span>{{ now()->translatedFormat('F Y') }}</span></div></article>
        <article><span class="pl-history-summary-icon pl-history-summary-icon--violet"><i class="bi bi-stopwatch" aria-hidden="true"></i></span><div><small>Rata-rata Penyelesaian</small><strong class="pl-history-summary-value-text">{{ $avgResolutionLabel }}</strong><span>Berdasarkan data tersedia</span></div></article>
    </section>

    <section class="pl-complaint-board">
        <form class="pl-complaint-filter pl-history-filter" method="get" action="{{ route('reports.index') }}" data-history-filter>
            <label class="pl-filter-search"><span class="pl-history-filter-label">Cari tiket atau resi</span><span class="pl-history-search-control"><i class="bi bi-search" aria-hidden="true"></i><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Nomor tiket, resi Wahana, resi 3PL, atau jenis complaint" aria-label="Cari nomor tiket atau resi" data-history-search></span></label>
            <label class="pl-filter-select"><span class="pl-history-filter-label">Bulan selesai</span><span><select name="month"><option value="">Semua bulan</option>@foreach([1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'] as $monthNumber=>$monthName)<option value="{{ $monthNumber }}" @selected((string)($filters['month'] ?? '')===(string)$monthNumber)>{{ $monthName }}</option>@endforeach</select><i class="bi bi-chevron-down" aria-hidden="true"></i></span></label>
            <label class="pl-filter-select"><span class="pl-history-filter-label">Tahun selesai</span><span><select name="year"><option value="">Semua tahun</option>@foreach($years as $year)<option value="{{ $year }}" @selected((string)($filters['year'] ?? '')===(string)$year)>{{ $year }}</option>@endforeach</select><i class="bi bi-chevron-down" aria-hidden="true"></i></span></label>
            <div class="pl-filter-actions"><a class="pl-filter-reset" href="{{ route('reports.index') }}">Reset</a><button class="pl-filter-submit" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i><span data-history-filter-label>Filter</span></button></div>
        </form>

        <div class="pl-list-heading"><div><span class="pl-list-heading-icon"><i class="bi bi-archive" aria-hidden="true"></i></span><span><strong>Daftar complaint ditutup</strong><small>Riwayat tiket vendor Anda</small></span></div><span class="pl-result-count">{{ number_format($complaints->total()) }} tiket</span></div>
        <div class="table-responsive pl-complaint-table-wrap">
            <table class="table pl-complaint-table pl-history-table align-middle">
                <colgroup><col class="pl-history-col-index"><col class="pl-history-col-ticket"><col class="pl-history-col-waybill"><col class="pl-history-col-third-waybill"><col class="pl-history-col-category"><col class="pl-history-col-update"><col class="pl-history-col-result"><col class="pl-history-col-created"><col class="pl-history-col-closed"><col class="pl-history-col-status"><col class="pl-history-col-actions"></colgroup>
                <thead><tr><th>No.</th><th>No. Tiket</th><th>No. Resi Wahana</th><th>No. Resi 3PL</th><th>Jenis Complaint</th><th>Update Terakhir</th><th>Hasil Penanganan Akhir</th><th>Tanggal Complaint</th><th>Tanggal Ditutup</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse($complaints as $index => $complaint)
                        <tr>
                            <td class="pl-row-number">{{ $complaints->firstItem() + $index }}</td>
                            <td><span class="pl-complaint-ticket">{{ $complaint->ticket_no }}</span></td>
                            <td>{{ $complaint->waybill_no ?: '—' }}</td>
                            <td>{{ $complaint->third_party_waybill ?: '—' }}</td>
                            <td><span class="pl-category-label">{{ $complaint->category ?: '—' }}</span></td>
                            <td class="pl-history-update-cell"><time>{{ $complaint->updated_at?->format('d M Y, H:i') ?: '-' }}</time><small>Aktivitas terakhir tercatat</small></td>
                            @php($finalHandling = $complaint->handlings->where('status', 'Submitted')->sortByDesc('version')->first())
                            <td class="pl-history-result-cell">{{ $finalHandling?->investigation ?: $complaint->handling_result ?: $complaint->handling_action ?: '-' }}</td>
                            <td>{{ $complaint->created_at?->format('d M Y') ?: '—' }}</td>
                            <td>{{ ($complaint->closed_at ?? $complaint->updated_at)?->format('d M Y H:i') ?: '—' }}</td>
                            <td><span class="pl-complaint-status pl-complaint-status--closed"><i aria-hidden="true"></i>Ditutup</span></td>
                            <td><a class="pl-view-complaint pl-view-complaint--detail" href="{{ route('reports.complaint.show',['complaint'=>$complaint->id]+request()->query()) }}" title="Detail tiket {{ $complaint->ticket_no }}" aria-label="Detail tiket {{ $complaint->ticket_no }}"><i class="bi bi-eye" aria-hidden="true"></i><span>Detail</span></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="11"><div class="pl-complaint-empty"><span><i class="bi bi-archive" aria-hidden="true"></i></span><strong>{{ filled($filters['search'] ?? null) || filled($filters['month'] ?? null) || filled($filters['year'] ?? null) ? 'Riwayat tidak ditemukan' : 'Belum ada complaint yang ditutup' }}</strong><small>{{ filled($filters['search'] ?? null) || filled($filters['month'] ?? null) || filled($filters['year'] ?? null) ? 'Ubah kata kunci atau periode, lalu coba lagi.' : 'Tiket akan tercatat di sini setelah VM melakukan penutupan resmi.' }}</small></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="pl-complaint-table-footer"><span>Menampilkan {{ $complaints->firstItem() ?? 0 }}–{{ $complaints->lastItem() ?? 0 }} dari {{ number_format($complaints->total()) }} complaint</span>@if($complaints->hasPages())<div class="pl-complaint-pagination">{{ $complaints->links() }}</div>@endif</footer>
    </section>
</section>
@endsection
