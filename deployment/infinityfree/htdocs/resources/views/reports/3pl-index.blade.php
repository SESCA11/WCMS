@extends('layout')

@section('content')
<section class="pl-complaint-page pl-history-page">
    <header class="pl-complaint-heading">
        <div>
            <x-ui.page-heading eyebrow="RUANG KERJA MITRA" title="Riwayat Keluhan" description="Daftar keluhan yang sudah ditutup oleh VM dan menjadi riwayat vendor Anda." />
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

    <section class="pl-complaint-board">
        <form class="pl-complaint-filter pl-history-filter" method="get" action="{{ route('reports.index') }}">
            <label class="pl-filter-search"><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Cari tiket atau resi</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="Cari no. tiket, resi, atau jenis complaint"></label>
            <label class="pl-filter-select"><span class="visually-hidden">Bulan</span><select name="month"><option value="">Semua bulan</option>@foreach([1=>'Januari',2=>'Februari',3=>'Maret',4=>'April',5=>'Mei',6=>'Juni',7=>'Juli',8=>'Agustus',9=>'September',10=>'Oktober',11=>'November',12=>'Desember'] as $monthNumber=>$monthName)<option value="{{ $monthNumber }}" @selected((string)($filters['month'] ?? '')===(string)$monthNumber)>{{ $monthName }}</option>@endforeach</select><i class="bi bi-chevron-down" aria-hidden="true"></i></label>
            <label class="pl-filter-select"><span class="visually-hidden">Tahun</span><select name="year"><option value="">Semua tahun</option>@foreach($years as $year)<option value="{{ $year }}" @selected((string)($filters['year'] ?? '')===(string)$year)>{{ $year }}</option>@endforeach</select><i class="bi bi-chevron-down" aria-hidden="true"></i></label>
            <div class="pl-filter-actions"><a class="pl-filter-reset" href="{{ route('reports.index') }}">Reset</a><button class="pl-filter-submit" type="submit"><i class="bi bi-funnel" aria-hidden="true"></i>Filter</button></div>
        </form>

        <div class="pl-list-heading"><div><span class="pl-list-heading-icon"><i class="bi bi-archive" aria-hidden="true"></i></span><span><strong>Daftar complaint ditutup</strong><small>Riwayat tiket vendor Anda</small></span></div><span class="pl-result-count">{{ number_format($complaints->total()) }} tiket</span></div>
        <div class="table-responsive pl-complaint-table-wrap">
            <table class="table pl-complaint-table pl-history-table align-middle">
                <thead><tr><th>No.</th><th>No. Tiket</th><th>No. Resi Wahana</th><th>No. Resi 3PL</th><th>Jenis Complaint</th><th>Hasil Penanganan Akhir</th><th>Tanggal Complaint</th><th>Tanggal Ditutup</th><th>Status</th><th>Aksi</th></tr></thead>
                <tbody>
                    @forelse($complaints as $index => $complaint)
                        <tr>
                            <td class="pl-row-number">{{ $complaints->firstItem() + $index }}</td>
                            <td><span class="pl-complaint-ticket">{{ $complaint->ticket_no }}</span></td>
                            <td>{{ $complaint->waybill_no ?: '—' }}</td>
                            <td>{{ $complaint->third_party_waybill ?: '—' }}</td>
                            <td><span class="pl-category-label">{{ $complaint->category ?: '—' }}</span></td>
                            @php($finalHandling = $complaint->handlings->where('status', 'Submitted')->sortByDesc('version')->first())
                            <td>{{ $finalHandling?->investigation ?: $complaint->handling_result ?: $complaint->handling_action ?: '-' }}</td>
                            <td>{{ $complaint->created_at?->format('d M Y') ?: '—' }}</td>
                            <td>{{ ($complaint->closed_at ?? $complaint->updated_at)?->format('d M Y H:i') ?: '—' }}</td>
                            <td><span class="pl-complaint-status pl-complaint-status--closed"><i aria-hidden="true"></i>Ditutup</span></td>
                            <td><div class="pl-history-actions"><a class="pl-view-complaint" href="{{ route('reports.complaint.show',['complaint'=>$complaint->id]+request()->query()) }}" title="Detail tiket {{ $complaint->ticket_no }}" aria-label="Detail tiket {{ $complaint->ticket_no }}"><i class="bi bi-eye" aria-hidden="true"></i></a><a class="pl-view-complaint" href="{{ route('reports.complaint.download',$complaint) }}" title="Unduh laporan {{ $complaint->ticket_no }}" aria-label="Unduh laporan {{ $complaint->ticket_no }}"><i class="bi bi-download" aria-hidden="true"></i></a></div></td>
                        </tr>
                    @empty
                        <tr><td colspan="10"><div class="pl-complaint-empty"><span><i class="bi bi-archive" aria-hidden="true"></i></span><strong>{{ filled($filters['search'] ?? null) || filled($filters['month'] ?? null) || filled($filters['year'] ?? null) ? 'Riwayat tidak ditemukan' : 'Belum ada complaint yang ditutup' }}</strong><small>{{ filled($filters['search'] ?? null) || filled($filters['month'] ?? null) || filled($filters['year'] ?? null) ? 'Ubah kata kunci atau periode, lalu coba lagi.' : 'Tiket akan tercatat di sini setelah VM melakukan penutupan resmi.' }}</small></div></td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="pl-complaint-table-footer"><span>Menampilkan {{ $complaints->firstItem() ?? 0 }}–{{ $complaints->lastItem() ?? 0 }} dari {{ number_format($complaints->total()) }} complaint</span>@if($complaints->hasPages())<div class="pl-complaint-pagination">{{ $complaints->links() }}</div>@endif</footer>
    </section>
</section>
@endsection
