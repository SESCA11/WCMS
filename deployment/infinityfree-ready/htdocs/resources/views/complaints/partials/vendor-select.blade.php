<label class="form-label" for="{{ $selectId ?? 'recommended_vendor_id' }}">Nama 3PL <span class="text-danger">*</span></label>
<select id="{{ $selectId ?? 'recommended_vendor_id' }}" class="form-select" name="{{ $fieldName ?? 'recommended_vendor_id' }}" required>
    <option value="">Pilih 3PL</option>
    @foreach($vendors as $vendor)
        <option value="{{ $vendor->id }}" @selected((string)($selectedVendorId ?? '') === (string)$vendor->id)>{{ $vendor->name }}{{ $vendor->code ? ' ('.$vendor->code.')' : '' }}</option>
    @endforeach
</select>
