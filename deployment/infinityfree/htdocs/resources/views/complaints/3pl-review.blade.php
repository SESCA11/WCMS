@extends('layout')

@section('content')
@php
    $canHandle = auth()->user()->role === '3pl'
        && auth()->user()->vendor_id
        && (int) $complaint->vendor_id === (int) auth()->user()->vendor_id
        && $complaint->assignments->contains(fn ($assignment) => (int) $assignment->vendor_id === (int) auth()->user()->vendor_id)
        && ! in_array($complaint->status, ['Closed', 'Rejected'], true);
    $actionGroups = \App\Models\Handling::ACTION_GROUPS;
    $latestAssignment = $complaint->assignments->sortByDesc('assigned_at')->first();
    $latestHandling = $complaint->handlings->where('status','Submitted')->sortByDesc('version')->first();
    $submittedHandlings = $complaint->handlings->where('status','Submitted')->sortByDesc('version')->values();
    $threeplStatus = $complaint->simpleStatusForRole('3pl');
    $statusTone = match ($threeplStatus) { 'New' => 'new', 'On Process', 'Dalam Penanganan' => 'working', 'Perlu Revisi', 'Perlu Perbaikan' => 'revision', 'Closed' => 'closed', default => 'waiting' };
    $canSubmitHandling = $canHandle && in_array($complaint->threepl_status,['Baru','Baru Ditugaskan','Tugas Diterima','Menunggu Penanganan','Sedang Ditangani','Perlu Revisi','Perlu Perbaikan'],true);
    $selectedMethod = request()->query('method') === 'details' ? 'details' : (request()->query('method') === 'excel' || $errors->hasAny(['excel_file','excel_import','selected_complaint_id']) ? 'excel' : 'manual');
    $savedAction = old('action', $draft?->action ?: '');
    $actionOptions = array_values(array_filter(\App\Models\Handling::actionOptions(), fn ($option) => $option !== 'Lainnya'));
    $actionOptions[] = 'Lainnya';
    $role = auth()->user()->role;
@endphp
<section class="pl-review-page">
    <header class="pl-review-page-heading">
        <a class="pl-review-back" href="{{ route('3pl.complaints') }}" aria-label="Kembali ke Complaint Saya"><i class="bi bi-arrow-left" aria-hidden="true"></i></a>
        <div><x-ui.page-heading eyebrow="RUANG KERJA 3PL" title="Tindakan 3PL" description="Detail tiket {{ $complaint->ticket_no }}" /></div>
    </header>

    @if($errors->any())<div class="alert alert-danger pl-feedback" role="alert"><i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i><span>{{ $errors->first() }}</span></div>@endif

    <section class="pl-review-summary" id="pl-review-summary" aria-label="Ringkasan tiket">
        <div class="pl-review-summary-heading"><span class="pl-review-summary-icon"><i class="bi bi-box-seam" aria-hidden="true"></i></span><strong>No. Tiket · {{ $complaint->ticket_no }}</strong><span class="pl-complaint-status pl-complaint-status--{{ $statusTone }}"><i aria-hidden="true"></i>{{ $threeplStatus }}</span></div>
        <div class="pl-review-summary-grid">
            <div><span>No. Resi Wahana</span><strong>{{ $complaint->waybill_no ?: 'Belum tersedia' }}</strong></div>
            <div><span>No. Resi 3PL</span><strong>{{ $complaint->third_party_waybill ?: 'Belum tersedia' }}</strong></div>
            <div><span>Jenis Complaint</span><strong>{{ $complaint->category ?: 'Belum tersedia' }}</strong></div>
            <div><span>Nama 3PL</span><strong>{{ $complaint->resolvedVendor()?->name ?: 'Belum tersedia' }}</strong></div>
            <div><span>Waktu Penanganan</span><strong>Dicatat otomatis oleh server saat dikirim</strong></div>
            <div><span>Prioritas</span><strong>{{ $complaint->priority ?: 'Belum ditetapkan' }}</strong></div>
            <div><span>SLA</span><strong>{{ $complaint->sla_deadline ? ($complaint->sla_deadline->isPast() ? 'Terlambat ' : 'Sisa ').(int)$complaint->sla_deadline->diffInHours(now()).' jam · '.$complaint->sla_deadline->format('d M Y H:i') : 'Belum ditetapkan' }}</strong></div>
            <div class="pl-review-summary-description"><span>Keluhan</span><strong>{{ $complaint->description ?: 'Belum ada deskripsi.' }}</strong></div>
        </div>
        <details class="pl-review-extra-details"><summary>Detail Tiket</summary>
            <div class="pl-review-summary-grid">
                <div><span>Tanggal Tiket</span><strong>{{ $complaint->created_at?->format('d M Y H:i') ?: '—' }}</strong></div>
                <div><span>Pelapor</span><strong>{{ $complaint->creator?->name ?: 'Belum tersedia' }}</strong></div>
                <div><span>Tanggal Assignment</span><strong>{{ $latestAssignment?->assigned_at?->format('d M Y H:i') ?: '—' }}</strong></div>
                <div><span>Di-assign oleh VM</span><strong>{{ $latestAssignment?->assigner?->name ?: 'VM' }}</strong></div>
                <div><span>Agen</span><strong>{{ $complaint->agent_name ?: 'Belum tersedia' }}{{ $complaint->agent_id ? ' / '.$complaint->agent_id : '' }}</strong></div>
                <div><span>PIC</span><strong>{{ $complaint->picUser?->name ?: ($complaint->pic ?: 'Belum tersedia') }}</strong></div>
                <div><span>Alamat / Lokasi Keluhan</span><strong>{{ $complaint->complaint_location ?: 'Belum tersedia' }}</strong></div>
                <div><span>Kota Asal → Tujuan</span><strong>{{ $complaint->origin_city ?: $complaint->agent_city ?: '—' }} → {{ $complaint->destination ?: '—' }}</strong></div>
                <div><span>Status Pengiriman</span><strong>{{ $complaint->last_status ?: 'Belum tersedia' }}</strong></div>
                @if(in_array($complaint->threepl_status,['Perlu Revisi','Perlu Perbaikan'],true))<div class="pl-review-summary-description"><span>Alasan revisi VM</span><strong>{{ $complaint->threepl_status_reason ?: $complaint->revisions->where('type','handling')->sortByDesc('created_at')->first()?->reason ?: 'VM meminta balasan diperbaiki.' }}</strong></div>@endif
                <div class="pl-review-summary-description"><span>Catatan VM</span><strong>{{ $latestAssignment?->instruction ?: $complaint->review_note ?: $complaint->verification_note ?: 'Tidak ada catatan.' }}</strong></div>
            </div>
        </details>
    </section>

    {{-- Update Penanganan is intentionally available from Monitoring Keluhan only.
         Keeping this detail page read-only prevents the old free-text form from
         being mistaken for the distinct monitoring update form. --}}
    @if(false)
    <section class="pl-review-work-card card shadow-sm border-0 p-3 p-md-4 mb-4" aria-labelledby="threepl-update-title">
        <div class="mb-3"><h2 class="h4" id="threepl-update-title">Update Tindakan 3PL</h2><p class="text-secondary mb-0">Catat perkembangan terbaru. Setiap update disimpan sebagai riwayat baru; bukti boleh ditambahkan.</p></div>
        <form method="post" action="{{ route('3pl.handling.update', $complaint) }}" enctype="multipart/form-data" class="row g-3" novalidate>@csrf
            <div class="col-md-5"><label class="form-label" for="progress-status">Status penanganan</label><select class="form-select" id="progress-status" name="progress_status" required><option value="">Pilih status</option>@foreach(['Dalam Pengecekan','Sedang Diproses','Dalam Pengiriman','Menunggu Informasi Customer','Paket Terkirim','Gagal Antar','Penanganan Selesai'] as $status)<option>{{ $status }}</option>@endforeach</select></div>
            <div class="col-12"><label class="form-label" for="progress-note">Catatan penanganan</label><textarea class="form-control" id="progress-note" name="progress_note" rows="3" maxlength="5000" required placeholder="Jelaskan tindakan atau perkembangan yang dilakukan."></textarea></div>
            <div class="col-md-7"><label class="form-label" for="progress-evidence">Bukti (opsional)</label><input class="form-control" id="progress-evidence" type="file" name="evidence" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime"><div class="form-text">Foto atau video, maksimal 50 MB.</div></div>
            <div class="col-12"><button class="btn btn-primary" type="submit">Kirim Update</button></div>
        </form>
        <hr><h3 class="h6">Riwayat Penanganan</h3>
        <ol class="list-unstyled mb-0">@forelse($complaint->handlings->where('progress_status')->sortByDesc('id') as $update)<li class="border-start border-3 ps-3 pb-3"><div class="d-flex flex-wrap justify-content-between gap-2"><strong>{{ $update->progress_status }}</strong><small class="text-secondary">{{ $update->created_at?->format('d M Y, H:i') }} · {{ $update->user?->name ?: '3PL' }}</small></div><p class="mb-1">{{ $update->progress_note }}</p>@foreach($update->evidences as $evidence)<a href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener">{{ $evidence->title }}</a>@endforeach</li>@empty<li class="text-secondary">Belum ada update penanganan.</li>@endforelse</ol>
    </section>
    @endif

    @if($complaint->followUps->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->isNotEmpty())
    <section class="card border-0 shadow-sm p-3 p-md-4 mb-4"><h2 class="h5">Riwayat Follow Up Customer</h2><p class="text-secondary small">Permintaan 3PL dan hasil konfirmasi CS yang terhubung dengan tiket ini.</p>
        @foreach($complaint->followUps->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->sortByDesc('created_at') as $request)
            <article class="border rounded p-3 mb-3"><div class="d-flex flex-wrap justify-content-between gap-2"><strong>{{ $request->issue_type }}</strong><span class="badge {{ $request->sent_to_vendor_at ? 'text-bg-success' : 'text-bg-warning' }}">{{ $request->sent_to_vendor_at ? 'Sudah Dikonfirmasi CS' : 'Menunggu Konfirmasi CS' }}</span></div><p class="mb-1 mt-2" style="white-space:pre-line">{{ $request->issue_details ?: '?' }}</p><small class="text-secondary">Diminta {{ $request->created_at?->format('d M Y, H:i') }} oleh {{ $request->creator?->name ?: '3PL' }}</small>
                @foreach($request->children->whereNotNull('sent_to_vendor_at')->sortByDesc('sent_to_vendor_at') as $entry)
                    <div class="border rounded bg-light p-3 mt-3"><div class="d-flex flex-wrap justify-content-between align-items-center gap-2"><strong>{{ $entry->creator?->name ?: 'CS' }}</strong><span class="badge text-bg-primary">{{ $entry->follow_up_status }}</span></div><small class="text-secondary">Hasil follow-up · {{ ($entry->contacted_at ?: $entry->created_at)?->format('d M Y, H:i') ?: '?' }} · Dikirim {{ $entry->sent_to_vendor_at?->format('d M Y, H:i') ?: '?' }}</small><p class="mb-0 mt-2" style="white-space:pre-line">{{ $entry->result }}</p><div class="border-top mt-3 pt-2"><div><strong class="small">Alamat alternatif:</strong> {{ $entry->customer_address ?: '-' }}</div><div><strong class="small">Telepon alternatif:</strong> {{ $entry->customer_phone ?: '-' }}</div></div>@if(filled($entry->additional_note))<div class="border-top mt-3 pt-2"><strong class="small">Catatan Tambahan CS</strong><p class="mb-0 mt-1" style="white-space:pre-line">{{ $entry->additional_note }}</p></div>@endif</div>
                @endforeach
            </article>
        @endforeach<a class="btn btn-outline-primary" href="{{ route('customer-followups.index') }}">Buka Follow Up Customer</a></section>
    @endif

    <section class="pl-review-timeline" aria-label="Perkembangan Tiket">
        <div class="pl-review-section-title">
            <span class="pl-review-section-number">02</span>
            <div>
                <h2>Perkembangan Tiket</h2>
                <p>Status dan perkembangan tiket ini berdasarkan data terbaru dari sistem.</p>
            </div>
        </div>
        <div class="pl-review-timeline-grid">
            <div class="pl-review-timeline-item">
                <div class="pl-review-timeline-badge pl-review-timeline-badge--{{ $statusTone }}"></div>
                <div class="pl-review-timeline-content">
                    <span class="pl-review-timeline-label">Status Saat Ini</span>
                    <strong class="pl-review-timeline-value">{{ $threeplStatus }}</strong>
                </div>
            </div>
            @if($latestHandling)
            <div class="pl-review-timeline-item">
                <div class="pl-review-timeline-badge pl-review-timeline-badge--working"></div>
                <div class="pl-review-timeline-content">
                    <span class="pl-review-timeline-label">Penanganan Terakhir</span>
                    <strong class="pl-review-timeline-value">{{ $latestHandling->action }}</strong>
                    <span class="pl-review-timeline-meta">{{ $latestHandling->submitted_at?->format('d M Y, H:i') ?: '—' }}</span>
                </div>
            </div>
            @endif
            <div class="pl-review-timeline-item">
                <div class="pl-review-timeline-badge pl-review-timeline-badge--waiting"></div>
                <div class="pl-review-timeline-content">
                    <span class="pl-review-timeline-label">SLA Deadline</span>
                    <strong class="pl-review-timeline-value">
                        @if($complaint->sla_deadline)
                            @if($complaint->sla_deadline->isPast()) Terlambat @else Sisa {{ (int)$complaint->sla_deadline->diffInHours(now()) }} jam @endif
                        @else Belum ditetapkan @endif
                    </strong>
                </div>
            </div>
        </div>
    </section>

    @if(request()->query('method') === 'handle' && !$complaint->accepted_at && $complaint->status === 'Dalam Penanganan')
    <section class="pl-review-work-card card shadow-sm border-0 p-3 p-md-4 mb-4" aria-labelledby="threepl-handle-title">
        <div class="mb-3"><h2 class="h4" id="threepl-handle-title">Tangani Keluhan</h2><p class="text-secondary mb-0">Pilih jenis penanganan dan simpan update pertama. Detail penanganan serta bukti bersifat opsional.</p></div>
        <form method="post" action="{{ route('3pl.handling.start', $complaint) }}" enctype="multipart/form-data" class="row g-3" novalidate>
            @csrf
            <div class="col-12"><label class="form-label fw-semibold" for="threeplHandleAction">Jenis Penanganan dari 3PL <span class="text-danger">*</span></label><select class="form-select" id="threeplHandleAction" name="action" required><option value="">Pilih jenis penanganan</option>@foreach(\App\Models\Handling::THREEPL_HANDLING_TYPES as $option)<option value="{{ $option }}" @selected(old('action') === $option)>{{ $option }}</option>@endforeach</select></div>
            <div class="col-12" id="threeplHandleOtherWrap" hidden><label class="form-label" for="threeplHandleOther">Keterangan Lainnya <span class="text-danger">*</span></label><input class="form-control" id="threeplHandleOther" name="action_other" maxlength="500" value="{{ old('action_other') }}"></div>
            <div class="col-12"><label class="form-label" for="threeplHandleDetail">Detail Penanganan <span class="text-secondary">(opsional)</span></label><textarea class="form-control" id="threeplHandleDetail" name="investigation" rows="4" maxlength="5000" placeholder="Jelaskan tindakan atau kondisi paket bila diperlukan.">{{ old('investigation') }}</textarea></div>
            <div class="col-12"><div class="accordion" id="threeplHandleEvidenceAccordion"><div class="accordion-item border rounded-3 overflow-hidden"><h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#threeplHandleEvidence" aria-expanded="false">Bukti Pendukung <span class="text-secondary ms-2">(opsional)</span></button></h2><div id="threeplHandleEvidence" class="accordion-collapse collapse"><div class="accordion-body"><label class="form-label" for="threeplHandleFiles">Upload foto/video</label><input class="form-control" id="threeplHandleFiles" type="file" name="evidence_files[]" multiple accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime"><div class="form-text">Maksimal 10 file, 50 MB per file.</div><div class="list-group mt-2" data-evidence-preview></div></div></div></div></div></div>
            <div class="col-12 d-flex gap-2"><a class="btn btn-outline-secondary" href="{{ route('3pl.complaints') }}">Batal</a><button class="btn btn-primary" type="submit"><i class="bi bi-check2-circle me-1"></i>Simpan Penanganan</button></div>
        </form>
    </section>
    <script>
    document.getElementById('threeplHandleAction')?.addEventListener('change', function () { const wrap=document.getElementById('threeplHandleOtherWrap'), input=document.getElementById('threeplHandleOther'); const show=this.value==='Lainnya'; wrap.hidden=!show; input.required=show; if(!show) input.value=''; });
    </script>
    @endif

    @if($canHandle)
        @if($selectedMethod === 'details')
        <section class="pl-review-work-card pl-review-readonly"><div class="pl-review-section-title"><div><h2>Detail Complaint</h2><p>Periksa informasi tiket, keluhan, prioritas, dan deadline sebelum memulai penanganan.</p></div></div><a class="btn btn-outline-secondary" href="{{ route('3pl.complaints') }}"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Complaint Saya</a></section>
        @elseif($canSubmitHandling)
        <details class="pl-review-work-card mb-4"><summary class="fw-semibold">Form hasil formal untuk review VM</summary><p class="text-secondary mt-2">Gunakan alur ini untuk mengirim laporan lengkap yang perlu direview VM. Update rutin cukup dicatat melalui Update Penanganan di atas.</p>
        <section class="pl-review-work-card card shadow-sm border-0 p-3 p-md-4" id="plLatestHandling">
            <div class="mb-3"><h2 class="h4 mb-1">{{ $selectedMethod === 'manual' ? 'Hasil Penanganan Complaint' : 'Import Hasil Penanganan Excel' }}</h2><p class="text-secondary mb-0">{{ $selectedMethod === 'manual' ? 'Lengkapi informasi hasil penanganan complaint berikut.' : 'Unduh template, isi data, lalu unggah untuk validasi dan preview.' }}</p></div>
            @if($selectedMethod === 'manual')
            <form method="post" action="{{ route('3pl.handling.save',$complaint) }}" enctype="multipart/form-data" id="plHandlingForm" novalidate data-wcms-confirm="Kirim hasil penanganan ini kepada VM untuk direview?" data-wcms-confirm-title="Kirim hasil penanganan" data-wcms-confirm-submit="Ya, Kirim ke VM">
                @csrf
                <input type="hidden" name="source" id="plHandlingSource" value="manual">
                <input type="hidden" name="input_method" value="manual">
                <input type="hidden" name="evidence_method" value="none" data-evidence-method>

                <div class="pl-handling-form-panel" data-handling-panel="manual">
                    <label class="pl-review-field">
                        <span>Jenis Penanganan <b>*</b></span>
                        <select class="form-select pl-action-select" name="action" id="plHandlingAction" required>
                            <option value="">Pilih jenis penanganan</option>
                            @foreach($actionGroups as $group => $options)
                                <optgroup label="{{ $group }}">
                                    @foreach($options as $option)
                                        <option value="{{ $option }}" @selected($savedAction === $option)>{{ $option }}</option>
                                    @endforeach
                                </optgroup>
                            @endforeach
                            @foreach(collect($actionOptions)->diff(collect($actionGroups)->flatten())->values() as $option)
                                <option value="{{ $option }}" @selected($savedAction === $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="pl-review-field" id="plHandlingOtherField" @if($savedAction !== 'Lainnya') hidden @endif><span>Masukkan Jenis Penanganan <b>*</b></span><input class="form-control pl-action-other-input" type="text" name="action_other" id="plHandlingOther" maxlength="500" @if($savedAction === 'Lainnya') required @endif value="{{ old('action_other',$draft?->action_other) }}" placeholder="Tuliskan jenis penanganan lainnya..."></label>
                    <label class="pl-review-field" style="grid-column:1/-1"><span>Deskripsi Penanganan <small class="text-secondary">(opsional untuk simpan progres)</small></span><textarea class="form-control" name="investigation" id="plHandlingInvestigation" rows="5" maxlength="5000" placeholder="Jelaskan tindakan atau perkembangan penanganan bila diperlukan...">{{ old('investigation',$draft?->investigation) }}</textarea></label>
                </div>

                <div class="accordion mb-4" id="handlingEvidenceAccordion" @if($errors->hasAny(['evidence_title','evidence_description','evidence_files'])) data-open-on-load="true" @endif>
                    <div class="accordion-item border rounded-3 overflow-hidden">
                        <h2 class="accordion-header" id="handlingEvidenceHeading">
                            <button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#threeplEvidencePanel" aria-expanded="false" aria-controls="threeplEvidencePanel">
                                <span><strong>Upload Bukti Penanganan</strong><small class="d-block text-secondary mt-1">Lampirkan foto atau video sebagai bukti pendukung hasil penanganan.</small></span><span class="badge text-bg-secondary ms-3">Opsional</span>
                            </button>
                        </h2>
                        <div id="threeplEvidencePanel" class="accordion-collapse collapse" aria-labelledby="handlingEvidenceHeading" data-bs-parent="#handlingEvidenceAccordion">
                            <div class="accordion-body"><div class="row g-3">
                                <div class="col-12"><label class="form-label" for="pl_evidence_files">Foto atau video (maks. 10 file, 50 MB per file)</label><input id="pl_evidence_files" class="form-control" type="file" name="evidence_files[]" accept="image/jpeg,image/png,image/gif,image/webp,video/mp4,video/webm,video/quicktime" multiple><div class="list-group mt-2" data-evidence-preview></div></div>
                                <div class="col-md-6"><label class="form-label" for="evidence_title">Nama bukti <span class="text-secondary">(opsional)</span></label><input class="form-control" id="evidence_title" type="text" name="evidence_title" maxlength="200" placeholder="Nama untuk semua bukti (opsional)"></div>
                                <div class="col-md-6"><label class="form-label" for="evidence_description">Catatan bukti <span class="text-secondary">(opsional)</span></label><input class="form-control" id="evidence_description" type="text" name="evidence_description" maxlength="2000" placeholder="Keterangan singkat"></div>
                            </div></div>
                        </div>
                    </div>
                </div>

                <div class="pl-review-form-actions"><a class="btn btn-outline-secondary" href="{{ route('3pl.monitoring') }}"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Batal</a><button class="btn btn-outline-secondary" type="submit" name="intent" value="progress"><i class="bi bi-save me-1" aria-hidden="true"></i>Simpan Draft</button><button class="btn btn-primary" type="submit" name="intent" value="submit" data-confirm-submit><i class="bi bi-send me-1" aria-hidden="true"></i>{{ $threeplStatus === 'New' ? 'Kirim Penanganan ke VM' : 'Kirim Update ke VM' }}</button></div>
                <p class="pl-submit-hint"><i class="bi bi-shield-check" aria-hidden="true"></i> Bukti foto atau video bersifat opsional. Pengiriman pertama memindahkan tiket ke Monitoring &amp; Bukti. Update berikutnya menambah riwayat pada tiket yang sama dan tidak mengubah deadline SLA.</p>
            </form>
            @else
                <form method="post" action="{{ route('3pl.handling.import.preview.submit') }}" enctype="multipart/form-data" class="card card-body bg-light border-0">
                    @csrf
                    <input type="hidden" name="selected_complaint_id" value="{{ $complaint->id }}">
                    <label class="form-label" for="threeplHandlingExcel">Pilih file Excel (.xlsx atau .xls, maksimal 5 MB)</label>
                    <input id="threeplHandlingExcel" type="file" name="excel_file" accept=".xlsx,.xls" class="form-control mb-3" required>
                    <p class="small text-secondary">File .xlsx atau .xls, maksimal 5 MB dan 500 tiket. Data serta assignment vendor akan divalidasi dan ditampilkan dalam pratinjau sebelum penyimpanan.</p>
                    <div class="d-flex flex-wrap gap-2">
                        <a class="btn btn-outline-secondary" href="{{ route('3pl.handling.template',$complaint) }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Template tiket ini</a>
                        <a class="btn btn-outline-secondary" href="{{ route('3pl.handling.import.template') }}"><i class="bi bi-download me-1" aria-hidden="true"></i>Template massal</a>
                        <button class="btn btn-primary" type="submit"><i class="bi bi-eye me-1" aria-hidden="true"></i>Validasi &amp; Preview</button>
                    </div>
                </form>
            @endif
        </section>
        </details>
        @else
        <section class="pl-review-work-card pl-review-readonly"><div class="pl-review-section-title"><div><h2>Penanganan</h2><p>{{ $complaint->accepted_at ? 'Penanganan tidak tersedia pada status tiket saat ini.' : 'Mulai penanganan untuk mencatat waktu mulai dan membuka formulir hasil.' }}</p></div></div>
            @if(!$complaint->accepted_at)
                <a class="pl-review-submit text-decoration-none" href="{{ route('3pl.handling.show', [$complaint, 'method' => 'handle']) }}#pl-review-summary"><i class="bi bi-play-fill" aria-hidden="true"></i> Tangani Complaint</a>
            @endif
        </section>
        @endif
    @else
        <section class="pl-review-work-card pl-review-readonly" id="plLatestHandling"><div class="pl-review-section-title"><span class="pl-review-section-number">01</span><div><h2>Hasil Penanganan</h2><p>Tindakan yang tersedia mengikuti status tiket saat ini.</p></div></div>
            @if($latestHandling)
                <div class="pl-saved-handling">
                    <div><span>Jenis Penanganan</span><strong>{{ $latestHandling->action_other ? $latestHandling->action.': '.$latestHandling->action_other : $latestHandling->action }}</strong></div>
                    @if(filled($latestHandling->investigation))<div><span>Hasil Pengecekan</span><p>{{ $latestHandling->investigation }}</p></div>@endif
                    @if(filled($latestHandling->handling_note))<div><span>Catatan Penanganan</span><p>{{ $latestHandling->handling_note }}</p></div>@endif
                    <span class="pl-saved-handling-meta">{{ $latestHandling->status==='Submitted' ? 'Dikirim' : 'Disimpan' }} {{ $latestHandling->submitted_at?->format('d M Y, H:i') ?: $latestHandling->created_at?->format('d M Y, H:i') }}</span>
                </div>
            @else
                <div class="pl-handling-empty"><span><i class="bi bi-clipboard2-x" aria-hidden="true"></i></span><strong>Belum ada hasil penanganan</strong></div>
            @endif
        </section>
    @endif

    @if($canSubmitHandling)
    @endif

    <section class="pl-review-work-card pl-review-conversation mb-4" aria-labelledby="pl-conversation-title">
        <div class="pl-review-section-title"><div><h2 id="pl-conversation-title">Percakapan Tiket</h2><p>Pesan dari VM dan CS yang dapat dibaca 3PL pada tiket ini.</p></div></div>
        <div class="pl-review-conversation-list">
            @forelse($complaint->messages->where('internal', false)->sortBy('created_at') as $message)
                <article class="pl-review-conversation-message"><div class="d-flex justify-content-between gap-2"><strong>{{ $message->user?->name ?: 'Pengguna WCMS' }}</strong><small>{{ $message->created_at?->format('d M Y, H:i') }}</small></div><p>{{ $message->body }}</p></article>
            @empty
                <p class="text-secondary mb-0">Belum ada pesan pada tiket ini.</p>
            @endforelse
        </div>
        @if($complaint->status !== 'Closed')
            <form method="post" action="{{ route('complaints.message', $complaint) }}" class="mt-3" data-wcms-confirm="Pesan akan dikirim kepada tim terkait tiket ini." data-wcms-confirm-title="Kirim pesan" data-wcms-confirm-submit="Kirim Pesan">@csrf
                <label class="form-label fw-semibold" for="pl-review-message">Kirim pesan</label><textarea class="form-control" id="pl-review-message" name="body" rows="3" maxlength="5000" required placeholder="Tulis pesan atau informasi tambahan untuk VM/CS..."></textarea>
                <button class="btn btn-primary mt-2" type="submit"><i class="bi bi-send me-1" aria-hidden="true"></i>Kirim Pesan</button>
            </form>
        @endif
    </section>

    <section class="pl-review-evidence-list" id="plEvidenceSection"><div class="pl-review-section-title"><div><h2>Bukti Tersimpan</h2><p>Buka bukti untuk memeriksa lampiran.</p></div><a href="{{ route('3pl.evidence.index',['search'=>$complaint->ticket_no]) }}">Semua bukti <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a></div>
        @if($complaint->evidences->isNotEmpty())
            <div class="pl-review-evidence-grid">
            @foreach($complaint->evidences as $evidence)
            @php
                $evidencePath=$evidence->path ?: parse_url($evidence->url ?: '',PHP_URL_PATH);
                $evidenceExtension=strtolower(pathinfo((string)$evidencePath,PATHINFO_EXTENSION));
                $isEvidenceImage=in_array($evidenceExtension,['jpg','jpeg','png','gif','webp'],true);
                $isEvidenceVideo=in_array($evidenceExtension,['mp4','webm','mov'],true);
                $evidenceBytes=$evidence->path && Storage::disk('public')->exists($evidence->path) ? Storage::disk('public')->size($evidence->path) : null;
            @endphp
            <article class="pl-review-evidence-card">
                <a class="pl-review-evidence-preview" href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener" aria-label="Tinjau {{ $evidence->title }}">
                    @if($isEvidenceImage)
                        <img src="{{ route('evidence.preview',$evidence) }}" alt="Pratinjau {{ $evidence->title }}" loading="lazy">
                    @else
                        <span><i class="bi {{ $isEvidenceVideo?'bi-play-btn-fill':($evidenceExtension==='pdf'?'bi-file-earmark-pdf-fill':'bi-file-earmark-text-fill') }}" aria-hidden="true"></i><small>{{ strtoupper($evidenceExtension ?: ($evidence->url?'LINK':'FILE')) }}</small></span>
                    @endif
                    <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                </a>
                <div class="pl-review-evidence-card-copy"><strong>{{ $evidence->title ?: basename($evidencePath) }}</strong><small>{{ $evidence->description ?: 'Lampiran complaint' }}</small><small class="text-secondary">{{ $evidenceBytes !== null ? number_format($evidenceBytes / 1048576, 2).' MB · ' : '' }}{{ $evidence->created_at?->format('d M Y, H:i') ?: 'Waktu tidak tersedia' }}</small><div><span>{{ $evidence->user?->name ?: 'Pengguna WCMS' }}</span><a href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener"><i class="bi bi-eye" aria-hidden="true"></i>Lihat</a><a href="{{ route('evidence.download',$evidence) }}"><i class="bi bi-download" aria-hidden="true"></i>Unduh</a></div></div>
            </article>
            @endforeach
            </div>
        @else
            <div class="pl-review-no-evidence"><i class="bi bi-paperclip" aria-hidden="true"></i><span>Belum ada bukti pada tiket ini.</span></div>
        @endif
    </section>

    <section class="complaint-handling-history-section mb-4">
        <div class="complaint-handling-history-heading">
            <span class="complaint-handling-history-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
            <div>
                <h2 class="complaint-handling-history-title">Riwayat Penanganan</h2>
                <p class="complaint-handling-history-subtitle">Catatan, instruksi, hasil, dan aktivitas terkait tiket ini dalam satu rangkaian.</p>
            </div>
            <span class="complaint-handling-history-count">{{ $activityTimeline->count() }} aktivitas</span>
        </div>
        @include('complaints.partials.handling-history', ['complaint' => $complaint, 'timeline' => $activityTimeline])
    </section>

</section>
@endsection

@push('scripts')
<script>
(()=>{
    const action=document.getElementById('plHandlingAction'),otherField=document.getElementById('plHandlingOtherField'),otherInput=document.getElementById('plHandlingOther'),note=document.getElementById('plHandlingInvestigation');
    const syncAction=()=>{const isOther=action?.value==='Lainnya';if(otherField)otherField.hidden=!isOther;if(otherInput){otherInput.required=Boolean(isOther);if(!isOther)otherInput.value='';}};action?.addEventListener('change',syncAction);syncAction();
    const noteCount=document.querySelector('[data-count-for="plHandlingInvestigation"]');
    note?.addEventListener('input',()=>{if(noteCount)noteCount.textContent=note.value.length;});
    const evidenceAccordion=document.getElementById('handlingEvidenceAccordion');
    if(evidenceAccordion?.dataset.openOnLoad==='true'){const panel=document.getElementById('threeplEvidencePanel');if(panel&&window.bootstrap?.Collapse)window.bootstrap.Collapse.getOrCreateInstance(panel,{toggle:false}).show();}
    const evidenceFile=document.getElementById('pl_evidence_files'), evidenceMethod=document.querySelector('[data-evidence-method]'), evidencePreview=document.querySelector('[data-evidence-preview]');
    let selectedEvidence=Array.from(evidenceFile?.files||[]);
    const renderEvidence=()=>{if(!evidenceFile)return;const transfer=new DataTransfer();selectedEvidence.forEach(file=>transfer.items.add(file));evidenceFile.files=transfer.files;evidenceMethod.value=selectedEvidence.length?'file':'none';const allowed=file=>['image/jpeg','image/png','image/gif','image/webp','video/mp4','video/webm','video/quicktime'].includes(file.type);const invalid=selectedEvidence.length>10?'Maksimal 10 file bukti.':selectedEvidence.some(file=>file.size>50*1024*1024)?'Ukuran setiap file maksimal 50 MB.':selectedEvidence.some(file=>!allowed(file))?'Format bukti harus berupa foto atau video yang didukung.':'';evidenceFile.setCustomValidity(invalid);evidencePreview.replaceChildren();selectedEvidence.forEach((file,index)=>{const item=document.createElement('div');item.className='list-group-item d-flex align-items-center justify-content-between gap-2';const details=document.createElement('div');details.className='d-flex align-items-center gap-2 min-w-0';if(file.type.startsWith('image/')){const preview=document.createElement('img');preview.src=URL.createObjectURL(file);preview.alt=`Pratinjau ${file.name}`;preview.className='rounded border';preview.style.cssText='width:52px;height:52px;object-fit:cover';details.append(preview);}else{const preview=document.createElement('video');preview.src=URL.createObjectURL(file);preview.muted=true;preview.preload='metadata';preview.className='rounded border';preview.style.cssText='width:72px;height:52px;object-fit:cover';details.append(preview);}const label=document.createElement('span');label.className='text-truncate';label.textContent=`${file.name} · ${(file.size/1024/1024).toFixed(2)} MB`;details.append(label);const remove=document.createElement('button');remove.type='button';remove.className='btn btn-sm btn-outline-danger';remove.textContent='Hapus';remove.setAttribute('aria-label',`Hapus ${file.name}`);remove.addEventListener('click',()=>{selectedEvidence.splice(index,1);renderEvidence();});item.append(details,remove);evidencePreview.append(item);});};
    evidenceFile?.addEventListener('change',()=>{selectedEvidence=Array.from(evidenceFile.files||[]);renderEvidence();});
    document.getElementById('plHandlingForm')?.addEventListener('submit',event=>{const form=event.currentTarget;if(action){action.required=true;if(note)note.required=true;if(otherInput)otherInput.required=action.value==='Lainnya';if(!form.reportValidity()){event.preventDefault();return;}}if(event.submitter?.value==='progress'){form.removeAttribute('data-wcms-confirm');return;}if(form.dataset.wcmsConfirmed==='1'){if(form.dataset.submitLocked==='1'){event.preventDefault();return;}form.dataset.submitLocked='1';window.setTimeout(()=>form.querySelectorAll('button[type="submit"]').forEach(button=>{button.disabled=true;button.setAttribute('aria-disabled','true');}),0);return;}form.dataset.wcmsConfirm='Kirim hasil penanganan ini kepada VM untuk direview?';form.dataset.wcmsConfirmTitle='Kirim hasil penanganan';form.dataset.wcmsConfirmSubmit='Ya, Kirim ke VM';});
})();
</script>
@endpush
