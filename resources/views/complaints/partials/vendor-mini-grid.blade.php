@php
    $selectedVendorId = $complaint->recommended_vendor_id ?: $complaint->vendor_id;
@endphp
<div class="vendor-mini-grid" role="list" aria-label="Vendor 3PL dari Master Data">
    @forelse($verificationVendors as $vendor)
        @php
            $codeKey = strtoupper(preg_replace('/[^A-Z0-9]/', '', (string) $vendor->code));
            $nameKey = strtolower((string) $vendor->name);
            $colorKey = match (true) {
                $codeKey === 'IDX' => 'idx',
                $codeKey === 'JNT' || str_contains($nameKey, 'j&t') => 'jnt',
                $codeKey === 'LEX' => 'lex',
                $codeKey === 'SAB' => 'sab',
                $codeKey === 'SAPX' => 'sapx',
                $codeKey === 'SICEPAT' || str_contains($nameKey, 'sicepat') => 'sicepat',
                default => 'default',
            };
            $selected = (string) $selectedVendorId !== '' && (string) $selectedVendorId === (string) $vendor->id;
            $initials = collect(preg_split('/\s+/', trim((string) $vendor->name)))
                ->filter()->take(2)->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))->implode('');
        @endphp
        <article class="vendor-mini-card vendor-mini-card--{{ $colorKey }}{{ $selected ? ' is-selected' : '' }}" role="listitem" aria-current="{{ $selected ? 'true' : 'false' }}">
            @if($selected)
                <span class="vendor-mini-check" aria-label="Vendor terpilih"><i class="bi bi-check-lg" aria-hidden="true"></i></span>
            @endif
            <span class="vendor-mini-logo" aria-hidden="true">
                @if($vendor->logoUrl())
                    <img src="{{ $vendor->logoUrl() }}" alt="" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
                    <span class="vendor-mini-fallback" hidden>{{ $initials ?: '3PL' }}</span>
                @else
                    <span class="vendor-mini-fallback">{{ $initials ?: '3PL' }}</span>
                @endif
            </span>
            <strong class="vendor-mini-name" title="{{ $vendor->name }}">{{ $vendor->name }}</strong>
            <span class="vendor-mini-code">{{ $vendor->code ?: 'Tanpa kode' }}</span>
            <span class="vendor-mini-status {{ $vendor->active ? 'is-active' : 'is-inactive' }}">
                <i class="bi {{ $vendor->active ? 'bi-check-circle-fill' : 'bi-pause-circle-fill' }}" aria-hidden="true"></i>
                {{ $vendor->active ? 'Aktif' : 'Tidak aktif' }}
            </span>
            @if($selected)
                <span class="vendor-mini-selected-label">{{ $complaint->source === 'CS' ? 'Dipilih CS' : 'Pilihan tiket' }}</span>
            @endif
        </article>
    @empty
        <div class="vendor-assignment-warning" role="alert">Data vendor belum tersedia pada Master Data 3PL.</div>
    @endforelse
</div>
