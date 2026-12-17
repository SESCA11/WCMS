<label @class(['vm-vendor-option', 'wcms-vendor-card', 'is-selected' => ($selected ?? false) && empty($fieldName)])>
    @if(!empty($fieldName))
        <input type="radio" name="{{ $fieldName }}" value="{{ $vendor->id }}" @checked($selected ?? false) required>
    @endif
    <span class="vm-vendor-logo">
        @if($vendor->logoUrl())
            <img src="{{ $vendor->logoUrl() }}" alt="Logo {{ $vendor->name }}" loading="lazy" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
            <span class="wcms-vendor-logo-placeholder" hidden>{{ $vendor->name }}</span>
        @else
            <span class="wcms-vendor-logo-placeholder">{{ $vendor->name }}</span>
        @endif
    </span>
    <span class="vm-vendor-copy"><strong>{{ $vendor->code }}</strong><small>{{ $vendor->name }}</small></span>
    <span class="wcms-vendor-check" aria-hidden="true"><i class="bi bi-check-lg"></i></span>
</label>
