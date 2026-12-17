@extends('layout')

@section('content')
@php
    $importFormat = $importFormat ?? 'Excel';
    $totalRows = count($rows);
    $vmImport = auth()->user()->role === 'vm';
    $validCount = $vmImport ? collect($rows)->where('status', 'valid')->count() : collect($rows)->where('valid', true)->count();
    $completionCount = $vmImport ? collect($rows)->where('status', 'completion')->count() : 0;
    $readyCount = $validCount + $completionCount;
    $duplicateCount = $vmImport ? collect($rows)->where('status', 'duplicate')->count() : 0;
    $completeCount = $vmImport ? collect($rows)->where('status', 'complete')->count() : 0;
    $invalidCount = $vmImport ? collect($rows)->where('status', 'invalid')->count() : $totalRows - $validCount;
    $ignoredBlankRows = $ignoredBlankRows ?? 0;
    $hasBlockingRows = $totalRows === 0 || ($vmImport && ($invalidCount > 0 || $duplicateCount > 0 || $completeCount > 0));
    $displayFields = $vmImport
        ? array_values(\App\Services\VmComplaintExcelImportService::HEADER_FIELDS)
        : array_values(\App\Services\ComplaintCsvFormat::CS_HEADER_FIELDS);
    $displayHeaders = $vmImport
        ? \App\Services\VmComplaintExcelImportService::headers()
        : \App\Services\ComplaintCsvFormat::csHeaders();
@endphp
<div class="complaint-create complaint-import-preview">
    <header class="complaint-create-heading">
        <x-ui.page-heading eyebrow="COMPLAINT OPERATIONS · IMPORT {{ strtoupper($importFormat) }}" title="Preview &amp; Validasi {{ $importFormat }}" :description="$vmImport ? 'Periksa hasil pencocokan resi. Baris pelengkapan akan memperbarui tiket terkait tanpa membuat tiket baru.' : 'Pastikan data yang valid sudah benar sebelum membuat tiket complaint.'" />
    </header>

    @if(!empty($databaseError))
        <div class="alert alert-danger complaint-create-errors" role="alert">{{ $databaseError }}</div>
    @endif
    @if($result)
        <div class="complaint-import-result {{ $result['failed'] ? 'has-failures' : 'is-success' }}" role="status">
            <span class="complaint-import-result-icon"><i class="bi {{ $result['failed'] ? 'bi-exclamation-circle' : 'bi-check-circle' }}" aria-hidden="true"></i></span>
            <div>
                <strong>Import selesai</strong>
                <p>{{ number_format($result['success']) }} data berhasil disimpan · {{ number_format($result['failed']) }} data gagal dan tidak disimpan.</p>
                @if($result['errors'])
                    <ul>@foreach($result['errors'] as $error)<li>{{ $error }}</li>@endforeach</ul>
                @endif
            </div>
            @if(!empty($errorReportToken))<a class="complaint-import-result-link" href="{{ route('complaints.import.errors', $errorReportToken) }}"><i class="bi bi-download" aria-hidden="true"></i> Unduh Laporan Error</a>@endif
            <a href="{{ route('complaints.list') }}" class="complaint-import-result-link">Buka Daftar Complaint <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </div>
    @endif

    <section class="complaint-import-summary" aria-label="Ringkasan validasi">
        <article><small>Total Baris Data</small><strong>{{ number_format($totalRows) }}</strong></article>
        <article class="is-valid"><small>Data Valid</small><strong>{{ number_format($validCount) }}</strong></article>
        <article class="is-invalid"><small>Data Tidak Valid</small><strong>{{ number_format($invalidCount) }}</strong></article>
        @unless($vmImport)
            <article><small>Baris Kosong Diabaikan</small><strong>{{ number_format($ignoredBlankRows) }}</strong></article>
        @endunless
        @if($vmImport)
            <article><small>Data Pelengkapan Tiket</small><strong>{{ number_format($completionCount) }}</strong></article>
            <article><small>Data Duplikat</small><strong>{{ number_format($duplicateCount) }}</strong></article>
            <article><small>Sudah Lengkap</small><strong>{{ number_format($completeCount) }}</strong></article>
        @endif
    </section>

    <section class="complaint-import-preview-card">
        <div class="complaint-import-preview-heading">
            <div>
                <h2>Periksa Baris {{ $importFormat }}</h2>
                <p>{{ $vmImport ? 'Hanya baris Valid dan Pelengkapan Tiket yang diproses. Tiket yang sudah lengkap dan baris duplikat dilewati.' : 'Data tidak valid tidak akan ikut disimpan. Perbaiki file lalu unggah ulang untuk mengimpor baris tersebut.' }}</p>
            </div>
            @if($token)
                <span class="complaint-import-preview-count">{{ $readyCount }} siap diproses</span>
                @if($invalidCount > 0)<a class="complaint-template-link" href="{{ route('complaints.import.errors', $token) }}"><i class="bi bi-download" aria-hidden="true"></i> Unduh Laporan Error</a>@endif
            @endif
        </div>
        <div class="table-responsive complaint-import-preview-table-wrap">
            <table class="table align-middle complaint-import-preview-table">
                <thead>
                    <tr>
                        <th scope="col">Baris</th>
                        @if($vmImport)<th scope="col">No. Tiket Terkait</th>@endif
                        @foreach($displayHeaders as $header)<th scope="col">{{ $header }}</th>@endforeach
                        <th scope="col">Hasil Validasi</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td class="complaint-import-row-number">{{ $row['row_number'] }}</td>
                            @if($vmImport)<td>{{ $row['matched_ticket_no'] ?? $row['values']['ticket_no'] ?: '-' }}</td>@endif
                            @foreach($displayFields as $field)
                                <td class="{{ $field === 'complaint_location' ? 'complaint-import-location' : ($field === 'description' ? 'complaint-import-description' : '') }}">{{ $row['values'][$field] ?: '-' }}</td>
                            @endforeach
                            <td>
                                @if($vmImport)
                                    @php($statusLabel = match($row['status'] ?? 'invalid') {'valid'=>'Valid','completion'=>'Pelengkapan Tiket','duplicate'=>'Duplikat','complete'=>'Sudah Lengkap',default=>'Tidak Valid'})
                                    @php($statusTone = match($row['status'] ?? 'invalid') {'valid'=>'is-valid','completion'=>'is-completion','complete'=>'is-complete','duplicate'=>'is-duplicate',default=>'is-invalid'})
                                    <span class="complaint-import-row-status {{ $statusTone }}">{{ $statusLabel }}</span>
                                    @if(!empty($row['errors']))<ul class="complaint-import-row-errors">@foreach($row['errors'] as $error)<li>Baris {{ $row['row_number'] }}: {{ $error }}</li>@endforeach</ul>@endif
                                @elseif($result && $row['valid'])
                                    <span class="complaint-import-row-status is-imported"><i class="bi bi-check2-circle" aria-hidden="true"></i> Berhasil diimpor</span>
                                @elseif($row['valid'])
                                    <span class="complaint-import-row-status is-valid"><i class="bi bi-check2-circle" aria-hidden="true"></i> Valid</span>
                                @else
                                    <span class="complaint-import-row-status is-invalid"><i class="bi bi-x-circle" aria-hidden="true"></i> Tidak valid</span>
                                    <ul class="complaint-import-row-errors">
                                        @foreach($row['errors'] as $error)
                                            <li>Baris {{ $row['row_number'] }}: {{ $error }}</li>
                                        @endforeach
                                    </ul>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($token)
            <div class="complaint-import-preview-footer">
                <form method="post" action="{{ route('complaints.import.cancel') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button type="submit" class="complaint-cancel-link">Batalkan</button>
                </form>
                <form method="post" action="{{ route('complaints.import.confirm') }}">
                    @csrf
                    <input type="hidden" name="token" value="{{ $token }}">
                    <button type="submit" class="complaint-submit-button" @disabled($readyCount === 0 || $hasBlockingRows)>
                        <i class="bi bi-cloud-arrow-up" aria-hidden="true"></i> {{ $vmImport ? 'Import Data yang Dapat Diproses' : 'Import Data Valid' }} ({{ $readyCount }})
                    </button>
                </form>
            </div>
        @else
            <div class="complaint-import-preview-footer">
                <a href="{{ route($vmImport ? 'complaints.list' : 'complaints.create') }}" class="complaint-cancel-link">Kembali</a>
            </div>
        @endif
    </section>
</div>
@endsection


