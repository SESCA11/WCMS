@extends('layout')

@section('content')
<section class="pl-complaint-page pl-import-preview">
    <header class="pl-complaint-heading"><div><x-ui.page-heading eyebrow="IMPORT PENANGANAN 3PL" title="Pratinjau Import Excel" description="{{ $preview['filename'] }} · {{ count($preview['rows']) }} baris valid · {{ count($preview['errors']) }} baris gagal @if($preview['selected_ticket_no']) · Tiket: {{ $preview['selected_ticket_no'] }} @endif" /></div><a class="pl-filter-reset" href="{{ $preview['selected_complaint_id'] ? route('3pl.handling.show',[$preview['selected_complaint_id'],'method'=>'excel']) : route('3pl.complaints') }}">Kembali</a></header>
    @if($preview['errors'])<div class="alert alert-warning" role="alert"><strong>Perbaiki kesalahan pada file Excel sebelum import.</strong> Tidak ada data yang akan disimpan selama masih terdapat baris tidak valid.</div>@else<div class="alert alert-success" role="status">Semua baris valid. Data akan disimpan dalam transaksi per tiket.</div>@endif
    <section class="pl-complaint-board">
        <div class="table-responsive pl-complaint-table-wrap"><table class="table pl-complaint-table align-middle pl-import-preview-table"><thead><tr><th>Baris Excel</th><th>No. Tiket</th><th>Jenis Penanganan</th><th>Hasil Penanganan</th><th>Upload Bukti Penanganan</th><th>Validasi</th></tr></thead><tbody>
            @foreach($preview['rows'] as $row)<tr><td>{{ $row['row'] }}</td><td>{{ $row['ticket_no'] }}</td><td>{{ $row['data']['action'] }}{{ ($row['data']['action_other'] ?? '') ? ': '.$row['data']['action_other'] : '' }}</td><td>{{ $row['data']['investigation'] }}</td><td>{{ $row['data']['evidence_url'] ?: '—' }}</td><td><span class="pl-import-valid">Valid</span></td></tr>@endforeach
            @foreach($preview['errors'] as $error)<tr class="table-danger"><td>{{ $error['row'] ?: '—' }}</td><td>{{ $error['ticket_no'] ?? '—' }}</td><td colspan="3">{{ $error['message'] }}</td><td><span class="pl-import-invalid">Tidak Valid</span></td></tr>@endforeach
            @if(!$preview['rows'] && !$preview['errors'])<tr><td colspan="6">Tidak ada baris untuk ditampilkan.</td></tr>@endif
        </tbody></table></div>
        <footer class="pl-complaint-table-footer"><span>{{ count($preview['rows']) }} valid · {{ count($preview['errors']) }} gagal</span><form method="post" action="{{ route('3pl.handling.import') }}">@csrf<input type="hidden" name="preview_token" value="{{ $token }}"><button class="pl-filter-submit" type="submit" @disabled(!$preview['rows'] || $preview['errors']) data-wcms-confirm="Import hasil penanganan yang sudah tervalidasi?" data-wcms-confirm-title="Import hasil penanganan" data-wcms-confirm-submit="Ya, Import Data">Import Data</button></form></footer>
    </section>
</section>
@endsection
