@if($vendor && $vendor->active)
    <article class="vendor-assignment-summary" aria-label="Vendor assignment yang dipilih CS">
        <span class="vendor-assignment-logo">
            @if($vendor->logoUrl())
                <img src="{{ $vendor->logoUrl() }}" alt="Logo {{ $vendor->name }}" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
                <span class="wcms-vendor-logo-placeholder" hidden>{{ $vendor->name }}</span>
            @else
                <span class="wcms-vendor-logo-placeholder">{{ $vendor->name }}</span>
            @endif
        </span>
        <span class="vendor-assignment-main">
            <span class="vendor-assignment-title">{{ $vendor->name }} <span class="vendor-assignment-code">{{ $vendor->code ?: 'Kode tidak tersedia' }}</span></span>
            <span class="vendor-assignment-meta">
                <span class="vendor-active-status"><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Aktif</span>
                <span class="vendor-selected-badge">Dipilih oleh {{ strtoupper($selectedBy?->role ?: 'CS') }}</span>
            </span>
            <span class="vendor-assignment-attribution">{{ $selectedBy?->name ?: 'Petugas CS tidak tercatat' }}@if($selectedAt) · {{ $selectedAt->format('d M Y, H:i') }} WIB @else · Waktu pemilihan tidak tercatat @endif</span>
        </span>
    </article>
@else
    <div class="vendor-assignment-warning" role="alert">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <span><strong>{{ $vendor ? 'Vendor tidak aktif' : 'Data vendor tidak ditemukan' }}</strong> — {{ $vendor ? 'Vendor pilihan CS sudah tidak aktif.' : 'ID vendor pilihan CS kosong atau tidak lagi tersedia pada master 3PL.' }} Perbarui pilihan vendor pada data tiket sebelum verifikasi atau assignment.</span>
    </div>
@endif
