@extends('layout')

@section('content')
<div class="complaint-create">
    <header class="complaint-create-heading">
        <x-ui.page-heading eyebrow="COMPLAINT OPERATIONS" title="Buat Tiket Complaint" :description="auth()->user()->role === 'cs' ? 'Catat data agen dan keluhan untuk diteruskan kepada VM.' : 'Simpan data pengiriman melalui input manual atau Excel.'" />
    </header>

    @if($errors->any())
        <div class="alert alert-danger complaint-create-errors" role="alert">
            <strong>Periksa kembali data berikut:</strong>
            <ul class="mb-0 mt-2">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <section class="complaint-create-card">
        <div class="complaint-create-tabs" role="tablist" aria-label="Metode input complaint">
            <button class="complaint-create-tab is-active" id="manual-tab" type="button" role="tab" aria-selected="true" aria-controls="manual-panel" data-complaint-tab="manual">
                <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
                <span><strong>Input Manual</strong><small>Isi satu tiket melalui form</small></span>
            </button>
            <button class="complaint-create-tab" id="excel-tab" type="button" role="tab" aria-selected="false" aria-controls="excel-panel" data-complaint-tab="excel" tabindex="-1">
                <i class="bi bi-upload" aria-hidden="true"></i>
                <span><strong>Import Excel</strong><small>Upload banyak tiket sekaligus</small></span>
            </button>
        </div>

        <div class="complaint-create-panel" id="manual-panel" role="tabpanel" aria-labelledby="manual-tab" data-complaint-panel="manual">
            <div class="complaint-section-heading">
                <span class="complaint-section-number">01</span>
                <div>
                    <h2>Informasi Tiket &amp; Pengiriman</h2>
                    <p>{{ auth()->user()->role === 'vm' ? 'Isi data pengiriman dan keluhan. Nomor tiket dibuat otomatis.' : 'Lengkapi data wajib sebelum tiket dikirim untuk diproses.' }}</p>
                </div>
            </div>

            <form method="post" action="{{ route('complaints.store') }}" class="complaint-entry-form" enctype="multipart/form-data" data-wcms-confirm="Simpan tiket complaint ini?" data-wcms-confirm-title="Konfirmasi penyimpanan" data-wcms-confirm-submit="Ya, Simpan">
                @csrf
                <div class="complaint-fields">
                    @if(auth()->user()->role === 'vm')
                        @if($vmTicket)
                            <input type="hidden" name="ticket_no" value="{{ $vmTicket->ticket_no }}">
                            <div class="complaint-field complaint-field-full vm-input-ticket-context"><i class="bi bi-ticket-perforated" aria-hidden="true"></i><span>Melengkapi tiket <strong>{{ $vmTicket->ticket_no }}</strong> ·</span></div>
                        @endif
                        <div class="complaint-field">
                            <label for="waybill_no">No. Resi Wahana <span>*</span></label>
                            <input id="waybill_no" class="form-control" name="waybill_no" value="{{ old('waybill_no', $vmTicket?->waybill_no) }}" placeholder="Masukkan nomor resi Wahana" required>
                        </div>
                        <div class="complaint-field">
                            <label for="third_party_waybill">No. Resi 3PL <span>*</span></label>
                            <input id="third_party_waybill" class="form-control" name="third_party_waybill" value="{{ old('third_party_waybill', $vmTicket?->third_party_waybill) }}" placeholder="Masukkan nomor resi 3PL" maxlength="100" required>
                        </div>
                        <div class="complaint-field">
                            @include('complaints.partials.vendor-select', ['vendors' => $vendors, 'fieldName' => 'recommended_vendor_id', 'selectedVendorId' => old('recommended_vendor_id', $vmTicket?->recommended_vendor_id)])
                        </div>
                        <div class="complaint-field">
                            <label for="category">Jenis Keluhan <span>*</span></label>
                            <select id="category" class="form-select" name="category" required>
                                <option value="">Pilih jenis keluhan</option>
                                @foreach($categories as $category)
                                    <option value="{{ $category }}" @selected(old('category', $vmTicket?->category) === $category)>{{ $category }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="complaint-field complaint-field-full"><label for="complaint_location">Alamat / Lokasi Keluhan <span>*</span></label><textarea id="complaint_location" class="form-control" name="complaint_location" rows="3" required>{{ old('complaint_location', $vmTicket?->complaint_location) }}</textarea><small class="complaint-field-help">Boleh diisi bebas dan menjadi snapshot alamat pada tiket.</small></div>
                    @else
                        <div class="complaint-field">
                            <label for="waybill_no">No. Resi Wahana <span>*</span></label>
                            <input id="waybill_no" class="form-control" name="waybill_no" value="{{ old('waybill_no') }}" placeholder="Masukkan nomor resi Wahana" maxlength="100" aria-describedby="cs-waybill-help" required>
                            <small class="complaint-field-help" id="cs-waybill-help">Wajib diisi. Nomor resi ini akan digunakan VM untuk verifikasi dan tampil di daftar tiket.</small>
                        </div>
                        <div class="complaint-field">
                            <label for="third_party_waybill">No. Resi 3PL <span>(jika tersedia)</span></label>
                            <input id="third_party_waybill" class="form-control" name="third_party_waybill" value="{{ old('third_party_waybill') }}" placeholder="Masukkan nomor resi 3PL jika tersedia" maxlength="100">
                        </div>
                        <div class="complaint-field">
                            @include('complaints.partials.vendor-select', ['vendors' => $vendors, 'fieldName' => 'recommended_vendor_id', 'selectedVendorId' => old('recommended_vendor_id')])
                        </div>
                        <div class="complaint-field">
                            <label for="agent_name">Nama Agen <span>*</span></label>
                            <input id="agent_name" class="form-control" name="agent_name" value="{{ old('agent_name') }}" placeholder="Contoh: Agen Galaxy Bekasi" required>
                        </div>
                        <div class="complaint-field">
                            <label for="agent_id">ID Agen <span>*</span></label>
                            <input id="agent_id" class="form-control" name="agent_id" value="{{ old('agent_id') }}" placeholder="Contoh: AG-BKS-0192" required>
                        </div>
                        @include('complaints.partials.city-autocomplete', ['id' => 'agent_city', 'name' => 'agent_city', 'label' => 'Kota Asal Agen', 'value' => old('agent_city', ''), 'placeholder' => 'Cari kota asal agen', 'initialValid' => old('agent_city') !== null && \App\Models\City::canonicalName(old('agent_city')) === old('agent_city')])
                        @include('complaints.partials.city-autocomplete', ['id' => 'destination', 'name' => 'destination', 'label' => 'Tujuan Pengiriman', 'value' => old('destination', ''), 'placeholder' => 'Cari kota tujuan', 'initialValid' => old('destination') !== null && \App\Models\City::canonicalName(old('destination')) === old('destination')])
                        <div class="complaint-field">
                            <label for="waybill_date">Tanggal Resi Dibuat <span>*</span></label>
                            <input id="waybill_date" class="form-control" type="date" name="waybill_date" value="{{ old('waybill_date') }}" aria-describedby="waybill-date-format" required>
                            <small class="complaint-field-help" id="waybill-date-format">Format tanggal: dd/mm/yyyy.</small>
                        </div>
                        <div class="complaint-field">
                            <label for="pic">PIC <span>*</span></label>
                            <input id="pic" class="form-control" name="pic" value="{{ old('pic') }}" placeholder="Ketik nama PIC" maxlength="150" required>
                        </div>
                        <div class="complaint-field">
                            <label for="last_status">Status Terakhir <span>*</span></label>
                            <input id="last_status" class="form-control" name="last_status" value="{{ old('last_status') }}" placeholder="Contoh: Dalam pengiriman" required>
                        </div>
                    @endif
                    <div class="complaint-field complaint-field-full">
                        <label for="description">{{ auth()->user()->role === 'vm' ? 'Deskripsi / Keluhan' : 'Deskripsi Keluhan' }} <span>*</span></label>
                        <textarea id="description" class="form-control" name="description" rows="4" placeholder="Jelaskan keluhan dengan ringkas dan jelas" required>{{ old('description', $vmTicket?->description) }}</textarea>
                        @if(auth()->user()->role === 'cs')
                            <small class="complaint-field-help"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Jenis Keluhan akan ditentukan VM pada menu Daftar Keluhan.</small>
                        @endif
                    </div>
                </div>
                @if(auth()->user()->role === 'cs' || auth()->user()->role === 'vm')
                    <section class="evidence-accordion" data-evidence-accordion data-open="false" data-existing-count="{{ $vmTicket?->evidences?->count() ?? 0 }}" @if($errors->hasAny(['evidence_title','evidence_description','evidence_file','evidence_url']) || old('evidence_url')) data-initial-open="true" @endif>
                        <button class="evidence-accordion-trigger" type="button" aria-expanded="false" aria-controls="createEvidencePanel">
                            <span class="evidence-accordion-icon"><i class="bi bi-paperclip" aria-hidden="true"></i></span>
                            <span class="evidence-accordion-copy"><strong>Bukti Keluhan</strong><small>Lampirkan foto atau dokumen pendukung</small></span>
                            <span class="evidence-accordion-meta"><span class="evidence-accordion-count" data-evidence-count hidden></span><i class="bi bi-chevron-down evidence-accordion-chevron" aria-hidden="true"></i></span>
                        </button>
                        <div class="evidence-accordion-panel" id="createEvidencePanel" aria-hidden="true"><div class="evidence-accordion-inner">
                        <div class="complaint-edit-evidence-upload">
                            <div class="complaint-field"><label for="evidence_title">Nama Bukti</label><input id="evidence_title" class="form-control" name="evidence_title" value="{{ old('evidence_title') }}" placeholder="Contoh: Foto kondisi paket"></div>
                            <div class="complaint-field"><label for="evidence_description">Keterangan</label><input id="evidence_description" class="form-control" name="evidence_description" value="{{ old('evidence_description') }}" placeholder="Keterangan bukti"></div>
                            <div class="complaint-field"><span class="evidence-field-label">Upload File</span><label class="evidence-dropzone" for="evidence_file" data-evidence-dropzone><input id="evidence_file" class="evidence-file-input" type="file" name="evidence_file" accept="image/*,video/*,.pdf,.doc,.docx"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i><span><strong data-evidence-prompt>Pilih file</strong> atau tarik ke sini</span><small>Foto, video, atau dokumen · Maksimal 50 MB</small><span class="evidence-selected-file" data-evidence-file-name hidden></span></label></div>
                            <div class="complaint-field"><label for="evidence_url">Tambahkan Link Bukti</label><input id="evidence_url" class="form-control" type="url" name="evidence_url" value="{{ old('evidence_url') }}" placeholder="https://..."><small class="complaint-field-help">Gunakan URL foto atau video yang dapat dibuka reviewer.</small></div>
                        </div>
                        @if($vmTicket?->evidences?->isNotEmpty())
                            <div class="mt-3"><strong>Bukti yang sudah tersimpan</strong>@foreach($vmTicket->evidences as $evidence)<div>{{ $evidence->title ?: basename($evidence->path ?: $evidence->url) }} <a href="{{ $evidence->url ?: route('evidence.preview', $evidence) }}" target="_blank" rel="noopener">Tinjau</a></div>@endforeach</div>
                        @endif
                        </div></div>
                    </section>
                @endif
                <div class="complaint-form-footer">
                    <a class="complaint-cancel-link" href="{{ route('dashboard') }}">Batal</a>
                    <button class="complaint-submit-button" type="submit"><i class="bi bi-send" aria-hidden="true"></i> {{ auth()->user()->role === 'vm' ? 'Simpan Data VM' : 'Submit Complaint' }}</button>
                </div>
            </form>
        </div>

        <div class="complaint-create-panel" id="excel-panel" role="tabpanel" aria-labelledby="excel-tab" data-complaint-panel="excel" hidden>
            <div class="complaint-import-heading">
                <span class="complaint-import-icon"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i></span>
                <div>
                    <h2>Import Tiket dari Excel</h2>
                    <p>Gunakan template agar seluruh kolom terbaca dengan benar.</p>
                </div>
                <div class="d-flex flex-wrap gap-2"><a class="complaint-template-link" href="{{ route('complaints.template') }}"><i class="bi bi-download" aria-hidden="true"></i> Template Excel</a></div>
            </div>
            @if(session('import_error_report_token'))
                <div class="alert alert-warning d-flex flex-wrap align-items-center justify-content-between gap-2" role="status"><span>Beberapa baris gagal diimpor. Unduh laporan untuk melihat nomor baris dan penyebabnya.</span><a class="btn btn-sm btn-outline-primary" href="{{ route('complaints.import.errors', session('import_error_report_token')) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Unduh Laporan Error</a></div>
            @endif

            <form method="post" action="{{ route('complaints.import') }}" enctype="multipart/form-data" class="complaint-import-form">
                @csrf
                <label class="complaint-dropzone" for="excel-file">
                    <input id="excel-file" class="complaint-file-input" type="file" name="excel_file" accept=".xlsx,.xls,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,application/vnd.ms-excel" required>
                    <span class="complaint-dropzone-icon"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i></span>
                    <strong>Pilih atau seret file Excel ke sini</strong>
                    <span class="complaint-dropzone-help">File akan diperiksa terlebih dahulu sebelum disimpan</span>
                    <span class="complaint-selected-file" data-selected-file hidden></span>
                </label>
                <p class="complaint-import-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Gunakan template sesuai format file (.xlsx atau .xls). No. Resi Wahana dan kolom bertanda * wajib diisi. File maksimal 5 MB dan 500 baris data.</p>

                <div class="complaint-excel-fields">
                    <span>Header sesuai template:</span>
                    @foreach(auth()->user()->role === 'cs' ? \App\Services\ComplaintCsvFormat::csHeaders() : \App\Services\VmComplaintExcelImportService::headers() as $column)
                        <code>{{ $column }}</code>
                    @endforeach
                </div>
                <div class="complaint-form-footer complaint-import-footer">
                    <button class="complaint-cancel-link complaint-tab-cancel" type="button" data-complaint-tab="manual">Kembali ke Input Manual</button>
                    <button class="complaint-submit-button" type="submit"><i class="bi bi-search" aria-hidden="true"></i> Preview &amp; Validasi File</button>
                </div>
            </form>
        </div>
    </section>
</div>

@push('scripts')
<script>
    (() => {
        const tabs = Array.from(document.querySelectorAll('.complaint-create-tab[data-complaint-tab]'));
        const panels = Array.from(document.querySelectorAll('[data-complaint-panel]'));
        const selectTab = (name) => {
            tabs.forEach((tab) => {
                const selected = tab.dataset.complaintTab === name;
                tab.classList.toggle('is-active', selected);
                tab.setAttribute('aria-selected', String(selected));
                tab.tabIndex = selected ? 0 : -1;
            });
            panels.forEach((panel) => {
                panel.hidden = panel.dataset.complaintPanel !== name;
            });
        };

        tabs.forEach((tab) => tab.addEventListener('click', () => selectTab(tab.dataset.complaintTab)));
        document.querySelectorAll('.complaint-tab-cancel').forEach((button) => {
            button.addEventListener('click', () => {
                selectTab(button.dataset.complaintTab);
                document.getElementById('manual-tab').focus();
            });
        });
        document.querySelectorAll('[data-vendor-search]').forEach((search) => {
            const select = document.getElementById(search.dataset.vendorSearch);
            search.addEventListener('input', () => {
                const term = search.value.trim().toLocaleLowerCase();
                Array.from(select?.options || []).forEach((option) => {
                    if (!option.value) return;
                    option.hidden = term !== '' && !(option.dataset.vendorLabel || option.textContent).toLocaleLowerCase().includes(term);
                });
            });
            search.addEventListener('search', () => search.dispatchEvent(new Event('input')));
        });

        const fileInput = document.getElementById('excel-file');
        const dropzone = document.querySelector('.complaint-dropzone');
        const fileName = document.querySelector('[data-selected-file]');
        const importForm = document.querySelector('.complaint-import-form');
        if (@json($errors->has('excel_file') || $errors->has('excel') || $errors->has('csv') || session()->has('import_error_report_token'))) {
            selectTab('excel');
        }
        fileInput?.addEventListener('change', () => {
            const file = fileInput.files?.[0];
            fileName.hidden = !file;
            fileName.textContent = file ? file.name : '';
            dropzone.classList.toggle('has-file', Boolean(file));
        });
        ['dragenter', 'dragover'].forEach((eventName) => dropzone?.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.add('is-dragging');
        }));
        ['dragleave', 'drop'].forEach((eventName) => dropzone?.addEventListener(eventName, (event) => {
            event.preventDefault();
            dropzone.classList.remove('is-dragging');
        }));
        dropzone?.addEventListener('drop', (event) => {
            const file = event.dataTransfer?.files?.[0];
            if (!file) return;
            const transfer = new DataTransfer();
            transfer.items.add(file);
            fileInput.files = transfer.files;
            fileInput.dispatchEvent(new Event('change', { bubbles: true }));
        });
        importForm?.addEventListener('submit', (event) => {
            const file = fileInput.files?.[0];
            if (!file) return;
            if (!/\.(xlsx|xls)$/i.test(file.name)) {
                event.preventDefault();
                window.wcmsNotify?.('error', 'Pilih file dengan ekstensi .xlsx atau .xls.', 'Format file tidak sesuai');
                return;
            }
            if (file.size > 5 * 1024 * 1024) {
                event.preventDefault();
                window.wcmsNotify?.('error', 'Ukuran file Excel maksimal 5 MB.', 'File terlalu besar');
            }
        });
    })();
</script>
<script>
(()=>document.querySelectorAll('[data-evidence-accordion]').forEach(accordion=>{
    const trigger=accordion.querySelector('.evidence-accordion-trigger'),panel=accordion.querySelector('.evidence-accordion-panel'),file=accordion.querySelector('[data-evidence-dropzone] input[type="file"]'),url=accordion.querySelector('input[type="url"]'),name=accordion.querySelector('[data-evidence-file-name]'),count=accordion.querySelector('[data-evidence-count]'),dropzone=accordion.querySelector('[data-evidence-dropzone]');
    const setOpen=open=>{accordion.dataset.open=open?'true':'false';trigger.setAttribute('aria-expanded',String(open));panel.setAttribute('aria-hidden',String(!open));};
    const updateCount=()=>{const total=Number(accordion.dataset.existingCount||0)+(file?.files?.length?1:0)+(url?.value.trim()?1:0);count.hidden=total===0;count.textContent=total===1?'1 File Terlampir':`${total} Lampiran`;};
    trigger.addEventListener('click',()=>setOpen(accordion.dataset.open!=='true'));
    file?.addEventListener('change',()=>{const selected=file.files?.[0];name.hidden=!selected;name.textContent=selected?selected.name:'';updateCount();});url?.addEventListener('input',updateCount);
    ['dragenter','dragover'].forEach(eventName=>dropzone?.addEventListener(eventName,event=>{event.preventDefault();dropzone.classList.add('is-dragging');}));
    ['dragleave','drop'].forEach(eventName=>dropzone?.addEventListener(eventName,event=>{event.preventDefault();dropzone.classList.remove('is-dragging');}));
    dropzone?.addEventListener('drop',event=>{const dropped=event.dataTransfer?.files?.[0];if(!dropped)return;const transfer=new DataTransfer();transfer.items.add(dropped);file.files=transfer.files;file.dispatchEvent(new Event('change',{bubbles:true}));});
    setOpen(accordion.dataset.initialOpen==='true');updateCount();
}))();
</script>
@endpush
@endsection


