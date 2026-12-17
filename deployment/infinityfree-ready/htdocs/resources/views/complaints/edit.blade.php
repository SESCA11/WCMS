@extends('layout')

@section('content')
@php($isVmInput = $inputSource === 'VM')
<div class="complaint-create">
    <header class="complaint-create-heading">
        <x-ui.page-heading eyebrow="COMPLAINT OPERATIONS / EDIT DATA" title="Edit Data Complaint" :description="'Perbarui informasi tiket '.$complaint->ticket_no.'. Data yang diubah akan tercatat pada aktivitas tiket.'" />
    </header>

    @if($errors->any())
        <div class="alert alert-danger complaint-create-errors" role="alert">
            <strong>Periksa kembali data berikut:</strong>
            <ul class="mb-0 mt-2">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="complaint-create-card">
        <div class="complaint-create-panel">
            <div class="complaint-section-heading">
                <span class="complaint-section-number"><i class="bi bi-pencil-square" aria-hidden="true"></i></span>
                <div>
                    <h2>{{ $isVmInput ? 'Data Pengiriman & Keluhan' : 'Informasi Tiket &amp; Pengiriman' }}</h2>
                    <p>Form {{ $inputSource }} mengikuti sumber input awal tiket. Perubahan tersimpan pada tiket dan riwayat aktivitas.</p>
                </div>
            </div>

            <form method="post" action="{{ route('complaints.update',$complaint) }}" class="complaint-entry-form" enctype="multipart/form-data" data-wcms-confirm="Simpan perubahan tiket {{ $complaint->ticket_no }}?" data-wcms-confirm-title="Simpan perubahan" data-wcms-confirm-submit="Ya, Simpan">
                @csrf
                @method('PUT')
                <div class="complaint-fields">
                    @unless($isVmInput)
                        <div class="complaint-field">
                            <label for="waybill_no">No. Resi Wahana <span>*</span></label>
                            <input id="waybill_no" class="form-control" name="waybill_no" value="{{ old('waybill_no',$complaint->waybill_no) }}" placeholder="Masukkan nomor resi Wahana" maxlength="100" required>
                            <small class="complaint-field-help">Wajib diisi agar nomor resi tampil pada daftar dan detail tiket VM.</small>
                        </div>
                    @endunless
                    @if($isVmInput)
                        <div class="complaint-field">
                            @include('complaints.partials.vendor-select', ['vendors' => $vendors, 'fieldName' => 'recommended_vendor_id', 'selectedVendorId' => old('recommended_vendor_id', $complaint->recommended_vendor_id)])
                        </div>
                        <div class="complaint-field">
                            <label for="third_party_waybill">No. Resi 3PL <span>(jika tersedia)</span></label>
                            <input id="third_party_waybill" class="form-control" name="third_party_waybill" value="{{ old('third_party_waybill',$complaint->third_party_waybill) }}" maxlength="100">
                        </div>
                        <div class="complaint-field">
                            <label for="waybill_no">No. Resi Wahana <span>*</span></label>
                            <input id="waybill_no" class="form-control" name="waybill_no" value="{{ old('waybill_no',$complaint->waybill_no) }}" placeholder="Masukkan nomor resi Wahana" maxlength="100" required>
                        </div>
                    @else
                        <div class="complaint-field">
                            <label for="third_party_waybill">No. Resi 3PL <span>*</span></label>
                            <input id="third_party_waybill" class="form-control" name="third_party_waybill" value="{{ old('third_party_waybill',$complaint->third_party_waybill) }}" maxlength="100" required>
                        </div>
                        <div class="complaint-field">
                            @include('complaints.partials.vendor-select', ['vendors' => $vendors, 'fieldName' => 'recommended_vendor_id', 'selectedVendorId' => old('recommended_vendor_id', $complaint->recommended_vendor_id)])
                        </div>
                        <div class="complaint-field">
                            <label for="agent_name">Nama Agen <span>*</span></label>
                            <input id="agent_name" class="form-control" name="agent_name" value="{{ old('agent_name',$complaint->agent_name) }}" placeholder="Contoh: Agen Galaxy Bekasi" maxlength="150" required>
                        </div>
                        <div class="complaint-field">
                            <label for="agent_id">ID Agen <span>*</span></label>
                            <input id="agent_id" class="form-control" name="agent_id" value="{{ old('agent_id',$complaint->agent_id) }}" placeholder="Contoh: AG-BKS-0192" maxlength="100" required>
                        </div>
                        @include('complaints.partials.city-autocomplete', ['id' => 'agent_city', 'name' => 'agent_city', 'label' => 'Kota Asal Agen', 'value' => old('agent_city', $complaint->agent_city), 'placeholder' => 'Cari kota asal agen', 'initialValid' => request()->old('agent_city') === null || \App\Models\City::canonicalName(old('agent_city')) === old('agent_city')])
                        @include('complaints.partials.city-autocomplete', ['id' => 'destination', 'name' => 'destination', 'label' => 'Tujuan Pengiriman', 'value' => old('destination', $complaint->destination), 'placeholder' => 'Cari kota tujuan', 'initialValid' => request()->old('destination') === null || \App\Models\City::canonicalName(old('destination')) === old('destination')])
                        <div class="complaint-field"><label for="waybill_date">Tanggal Resi Dibuat <span>*</span></label><input id="waybill_date" class="form-control" type="date" name="waybill_date" value="{{ old('waybill_date',$complaint->waybill_date?->format('Y-m-d')) }}" required></div>
                        <div class="complaint-field"><label for="pic">PIC <span>*</span></label><input id="pic" class="form-control" name="pic" value="{{ old('pic',$complaint->pic) }}" placeholder="Ketik nama PIC" maxlength="150" required></div>
                        <div class="complaint-field"><label for="last_status">Status Terakhir <span>*</span></label><input id="last_status" class="form-control" name="last_status" value="{{ old('last_status',$complaint->last_status) }}" maxlength="150" required></div>
                    @endif
                        <div class="complaint-field complaint-field-full">
                            <small class="complaint-field-help"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Jenis Keluhan ditentukan oleh VM pada menu Daftar Keluhan.</small>
                        </div>
                    <div class="complaint-field complaint-field-full">
                        <label for="description">Keluhan <span>*</span></label>
                        <textarea id="description" class="form-control" name="description" rows="4" placeholder="Jelaskan keluhan dengan ringkas dan jelas" required>{{ old('description',$complaint->description) }}</textarea>
                    </div>
                </div>
                @if(in_array(auth()->user()->role, ['cs', 'vm'], true))
                <section class="complaint-edit-evidence" aria-labelledby="editEvidenceHeading">
                    <div class="complaint-edit-evidence-heading">
                        <span><i class="bi bi-paperclip" aria-hidden="true"></i></span>
                        <div>
                            <h2 id="editEvidenceHeading">Bukti Pendukung</h2>
                            <p>Tambahkan foto atau dokumen untuk melengkapi informasi complaint. Bukti yang sudah diunggah tetap tersimpan.</p>
                        </div>
                    </div>
                    @if($complaint->evidences->isNotEmpty())
                        <div class="complaint-edit-evidence-list">
                            @foreach($complaint->evidences as $evidence)
                                <article class="complaint-edit-evidence-item">
                                    <span class="complaint-edit-evidence-file"><i class="bi bi-file-earmark-text" aria-hidden="true"></i></span>
                                    <div class="complaint-edit-evidence-copy">
                                        <strong>{{ $evidence->title }}</strong>
                                        <small>{{ $evidence->description ?: 'Tidak ada keterangan' }} · {{ $evidence->created_at?->format('d M Y, H:i') }}</small>
                                    </div>
                                    <a href="{{ route('evidence.download',$evidence) }}" class="complaint-edit-evidence-download" aria-label="Unduh bukti {{ $evidence->title }}" title="Unduh bukti">
                                        <i class="bi bi-download" aria-hidden="true"></i>
                                    </a>
                                </article>
                            @endforeach
                        </div>
                    @else
                        <p class="complaint-edit-evidence-empty"><i class="bi bi-info-circle" aria-hidden="true"></i> Belum ada bukti yang diunggah.</p>
                    @endif
                    <div class="complaint-edit-evidence-upload">
                        <div class="complaint-field">
                            <label for="evidence_title">Judul Bukti</label>
                            <input id="evidence_title" class="form-control" name="evidence_title" value="{{ old('evidence_title') }}" placeholder="Contoh: Foto kondisi paket">
                        </div>
                        <div class="complaint-field">
                            <label for="evidence_description">Keterangan Bukti</label>
                            <input id="evidence_description" class="form-control" name="evidence_description" value="{{ old('evidence_description') }}" placeholder="Tambahkan keterangan (opsional)">
                        </div>
                        <div class="complaint-field complaint-field-full">
                            <label for="evidence_file">Upload File</label>
                            <input id="evidence_file" class="form-control" type="file" name="evidence_file" accept="image/*,video/*,.pdf,.doc,.docx">
                            <small class="complaint-field-help">Foto, video, atau dokumen. Maksimal 50 MB.</small>
                        </div>
                        <div class="complaint-field complaint-field-full">
                            <label for="evidence_url">Masukkan Link</label>
                            <input id="evidence_url" class="form-control" type="url" name="evidence_url" value="{{ old('evidence_url') }}" placeholder="https://...">
                        </div>
                    </div>
                </section>
                @endif
                <div class="complaint-form-footer">
                    <a class="complaint-cancel-link" href="{{ route('complaints.list') }}">Batal</a>
                    <button class="complaint-submit-button" type="submit"><i class="bi bi-check2-circle" aria-hidden="true"></i> Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </section>
</div>
@endsection
