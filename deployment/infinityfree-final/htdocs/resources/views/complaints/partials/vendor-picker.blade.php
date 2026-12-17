<div class="vm-vendor-options wcms-vendor-picker {{ $pickerClass ?? '' }}" role="radiogroup" aria-label="Pilih 3PL">
    @forelse($vendors as $vendor)
        @include('complaints.partials.vendor-card', [
            'vendor' => $vendor,
            'fieldName' => $fieldName ?? 'recommended_vendor_id',
            'selected' => (string)($selectedVendorId ?? '') === (string)$vendor->id,
        ])
    @empty
        <div class="alert alert-warning mb-0">Belum ada 3PL aktif di Master Data.</div>
    @endforelse
</div>
