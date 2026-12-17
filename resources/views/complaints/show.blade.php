@extends('layout')

@section('content')
@php
    $isCsViewer = auth()->user()->role === 'cs';
    $viewerRole = auth()->user()->role;
    $submittedReports = $complaint->handlings->where('status', 'Submitted')->sortByDesc('version')->values();
    $latestSubmittedReport = $submittedReports->first();
    $canVmReviewHandling = auth()->user()->role === 'vm'
        && in_array($complaint->status, ['Reopen', 'Dalam Penanganan', 'Diajukan untuk Review VM'], true)
        && $latestSubmittedReport
        && ! in_array($latestSubmittedReport->review_status, ['Accepted', 'Revision Requested'], true);
    $isVmVerification = auth()->user()->role === 'vm' && in_array($complaint->status, ['New', 'Baru', 'Menunggu Verifikasi'], true) && $complaint->verified_by === null;
    $detailVendor = $complaint->vendor ?: $complaint->recommendedVendor;
    $selectedVendor = $complaint->recommendedVendor ?: $complaint->vendor;
    $selectedVendorId = $complaint->recommended_vendor_id ?: $complaint->vendor_id;
    $vendorReadyForAssignment = $selectedVendor && $selectedVendor->active;
    // Verification displays the persisted ticket snapshot. Missing values
    // fields are rendered as '-' and must not hide the VM review controls.
    $missingInitialData = [];
    $nextStepGuidance = match ($viewerRole) {
        'cs' => match ($complaint->status) {
            'New', 'Baru', 'Menunggu Verifikasi' => ['owner' => 'VM', 'message' => 'Tiket menunggu pemeriksaan data oleh VM sebelum dapat diteruskan ke 3PL.'],
            'Siap Assignment' => ['owner' => 'VM', 'message' => 'Data tiket sudah diverifikasi. VM perlu menetapkan 3PL agar penanganan dimulai.'],
            'Dalam Penanganan', 'Perlu Revisi', 'Revisi Penanganan' => ['owner' => '3PL', 'message' => '3PL sedang menangani tiket. Pantau progres, catatan, dan bukti pada riwayat tiket.'],
            'Diajukan untuk Review VM' => ['owner' => 'VM', 'message' => 'Hasil penanganan sudah dikirim dan sedang menunggu review VM.'],
            'Siap Ditutup' => ['owner' => 'VM', 'message' => 'Tindak lanjut selesai. VM perlu melakukan final close untuk menutup tiket.'],
            'Closed' => ['owner' => 'Selesai', 'message' => 'Tiket sudah ditutup. Riwayat penanganan dan bukti tetap tersedia di halaman ini.'],
            'Rejected' => ['owner' => 'Selesai', 'message' => 'Tiket berstatus ditolak. Lihat riwayat untuk mengetahui catatan keputusan.'],
            default => ['owner' => 'Tim terkait', 'message' => 'Belum ada formulir tindak lanjut untuk role Anda pada status ini. Periksa status dan riwayat tiket untuk melihat perkembangan terbaru.'],
        },
        'vm' => match ($complaint->status) {
            'Dalam Penanganan', 'Perlu Revisi', 'Revisi Penanganan' => ['owner' => '3PL', 'message' => 'Tiket masih dalam proses penanganan 3PL. Review tersedia setelah 3PL mengirim hasil penanganan.'],
            'Diajukan untuk Review VM' => ['owner' => '3PL', 'message' => 'Belum ada hasil penanganan yang menunggu review. 3PL perlu mengirim hasil terlebih dahulu.'],
            'Perlu Revisi Data' => ['owner' => 'CS', 'message' => 'CS perlu melengkapi data yang diminta sebelum verifikasi dapat dilanjutkan.'],
            'Menunggu Informasi CS' => ['owner' => 'CS', 'message' => 'Tiket menunggu jawaban CS atas informasi yang diminta VM.'],
            'Menunggu Follow-up Customer' => ['owner' => 'CS', 'message' => 'CS sedang menghubungi customer. Hasil follow-up akan tercatat pada riwayat tiket.'],
            'Rejected' => ['owner' => 'Selesai', 'message' => 'Tiket berstatus ditolak. Lihat riwayat untuk mengetahui catatan keputusan.'],
            default => ['owner' => 'Tim terkait', 'message' => 'Belum ada formulir tindak lanjut untuk role Anda pada status ini. Periksa status dan riwayat tiket untuk melihat perkembangan terbaru.'],
        },
        '3pl' => match ($complaint->status) {
            'Diajukan untuk Review VM' => ['owner' => 'VM', 'message' => 'Hasil penanganan sudah dikirim. Tunggu review VM atau instruksi revisi pada tiket ini.'],
            'Menunggu Follow-up Customer', 'Menunggu Informasi CS' => ['owner' => 'CS', 'message' => 'Tiket menunggu tindak lanjut atau konfirmasi CS. Perkembangan akan muncul di riwayat tiket.'],
            'Siap Ditutup' => ['owner' => 'VM', 'message' => 'Penanganan sudah selesai dan menunggu final close dari VM.'],
            'Closed' => ['owner' => 'Selesai', 'message' => 'Tiket sudah ditutup. Riwayat penanganan dan bukti tetap tersedia di halaman ini.'],
            'Rejected' => ['owner' => 'CS', 'message' => 'Tiket berstatus ditolak. Hubungi CS jika perlu klarifikasi atas keputusan tersebut.'],
            default => ['owner' => 'Tim terkait', 'message' => 'Belum ada formulir tindak lanjut untuk role Anda pada status ini. Periksa status dan riwayat tiket untuk melihat perkembangan terbaru.'],
        },
        default => ['owner' => 'Tim terkait', 'message' => 'Periksa status dan riwayat tiket untuk melihat perkembangan terbaru.'],
    };
    $currentStep = match ($complaint->status) {
        'Siap Assignment' => 2,
        'Dalam Penanganan', 'Perlu Revisi', 'Revisi Penanganan' => 3,
        'Diajukan untuk Review VM' => 4,
        'Menunggu Follow-up Customer', 'Siap Ditutup' => 5,
        'Closed' => 6,
        default => 1,
    };
    $statusTone = match ($complaint->status) {
        'New', 'Baru' => 'new',
        'Menunggu Verifikasi' => 'pending',
        'Perlu Revisi Data' => 'revision',
        'Siap Assignment', 'Dalam Penanganan' => 'active',
        'Diajukan untuk Review VM' => 'review',
        'Perlu Revisi', 'Revisi Penanganan' => 'revision',
        'Menunggu Follow-up Customer', 'Siap Ditutup' => 'followup',
        'Closed' => 'closed',
        'Rejected' => 'rejected',
        default => 'neutral',
    };
@endphp
<div class="complaint-detail">

@if ($errors->any())
    <div class="alert alert-danger complaint-detail-alert">
        <strong>Data belum dapat diproses.</strong>
        <ul class="mb-0 mt-2">
            @foreach ($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if (session('success'))
    <div class="alert alert-success">{{ session('success') }}</div>
@endif

<x-ui.page-heading eyebrow="COMPLAINT OPERATIONS · DETAIL TIKET" :title="$isVmVerification ? 'Detail Complaint' : $complaint->ticket_no" :description="$isVmVerification ? null : 'Ringkasan informasi, progres, dan tindak lanjut tiket complaint.'">
    <x-slot:meta>
        <div class="complaint-detail-hero-meta">
            <span class="complaint-detail-hero-label">Detail Riwayat Keluhan</span>
            <span class="complaint-detail-status complaint-status-pill wcms-status--{{ \App\Models\Complaint::statusTone($complaint->simpleStatusForRole()) }}" data-complaint-current-status>{{ $complaint->simpleStatusForRole() }}</span>
            <span class="complaint-detail-hero-fact"><i class="bi bi-upc-scan" aria-hidden="true"></i><b>{{ $complaint->ticket_no }}</b></span>
            <span class="complaint-detail-hero-fact"><i class="bi bi-building" aria-hidden="true"></i>{{ $detailVendor?->name ?: 'Vendor belum dipilih' }}</span>
            <span class="complaint-detail-hero-fact"><i class="bi bi-calendar3" aria-hidden="true"></i>{{ $complaint->created_at?->format('d M Y, H:i') ?: '-' }}</span>
            <span class="complaint-detail-hero-fact"><i class="bi bi-clock-history" aria-hidden="true"></i>SLA {{ $complaint->sla_deadline?->format('d M Y, H:i') ?: 'Belum ditetapkan' }}</span>
            @if($complaint->priority)<span class="complaint-detail-priority complaint-detail-priority--{{ strtolower($complaint->priority) }}">{{ $complaint->priority }}</span>@endif
        </div>
        @if($isVmVerification)
            <p>No. Tiket <strong>{{ $complaint->ticket_no }}</strong> · Dibuat {{ $complaint->created_at?->format('d M Y, H:i') }} · Sumber {{ $complaint->source }}</p>
        @endif
    </x-slot:meta>
    <div class="complaint-detail-toolbar">
        @if(auth()->user()->role==='cs'&&$complaint->created_by===auth()->id()&&in_array($complaint->status,['Menunggu Verifikasi','Perlu Revisi Data'],true))
            <a class="complaint-detail-toolbar-button complaint-detail-edit-button" href="{{ route('complaints.edit',$complaint) }}"><i class="bi bi-pencil-square" aria-hidden="true"></i><span>Edit Tiket</span></a>
            <form method="post" action="{{ route('complaints.destroy',$complaint) }}" data-wcms-confirm="Hapus tiket {{ $complaint->ticket_no }} secara permanen beserta riwayat dan data terkait? Tindakan ini tidak dapat dibatalkan." data-wcms-confirm-title="Hapus tiket permanen" data-wcms-confirm-submit="Ya, Hapus Permanen">
                @csrf
                @method('DELETE')
                <button class="complaint-detail-toolbar-button complaint-detail-delete-button" type="submit"><i class="bi bi-trash3" aria-hidden="true"></i><span>Hapus</span></button>
            </form>
        @endif
        <button type="button" class="complaint-detail-toolbar-button" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i><span>Cetak</span></button>
        <button class="complaint-detail-toolbar-button" type="button" onclick="bootstrap.Tab.getOrCreateInstance(document.querySelector('#history-tab')).show()"><i class="bi bi-clock-history" aria-hidden="true"></i><span>Riwayat</span></button>
        <a class="complaint-detail-toolbar-button" href="{{ route(auth()->user()->role==='3pl'?'3pl.complaints':'complaints.list', auth()->user()->role==='vm' ? request()->query() : []) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i><span>{{ auth()->user()->role==='vm' ? 'Kembali ke Daftar Tiket' : 'Kembali' }}</span></a>
    </div>
</x-ui.page-heading>

@if($isVmVerification)
    <section class="vm-complaint-overview" aria-labelledby="vmComplaintOverviewTitle">
        <div class="vm-complaint-overview-heading">
            <div><span class="vm-overview-kicker">INFORMASI TIKET</span><h2 id="vmComplaintOverviewTitle">{{ $complaint->ticket_no }}</h2></div>
            <span class="vm-overview-source">{{ $complaint->source }}</span>
        </div>
        <div class="vm-review-fields vm-complaint-overview-fields">
            <div><span>Sumber Laporan</span><strong>Input {{ $complaint->inputSource() }}</strong></div>
            <div><span>3PL Pelapor</span><strong>{{ $complaint->reportingVendor?->name ?: ($complaint->source === '3PL' ? ($complaint->resolvedVendor()?->name ?: 'Tidak tersedia') : '-') }}</strong></div>
            <div><span>Nama Petugas Penginput</span><strong>{{ $complaint->creator?->name ?: '-' }}</strong></div>
            <div><span>Tanggal &amp; Waktu Input</span><strong>{{ ($complaint->submitted_at ?: $complaint->created_at)?->format('d M Y, H:i') ?: '-' }}</strong></div>
            <div><span>Jenis Complaint</span><strong>{{ $complaint->category ?: '-' }}</strong></div>
            <div><span>No. Resi Wahana</span><strong>{{ $complaint->waybill_no ?: 'Belum diisi' }}</strong></div>
            <div><span>No. Resi 3PL</span><strong>{{ $complaint->third_party_waybill ?: 'Belum diisi' }}</strong></div>
            <div><span>Nama Agen</span><strong>{{ $complaint->agent_name ?: '-' }}</strong></div>
            <div><span>ID Agen</span><strong>{{ $complaint->agent_id ?: '-' }}</strong></div>
            <div><span>Kota Asal</span><strong>{{ $complaint->agent_city ?: '-' }}</strong></div>
            <div><span>Tujuan</span><strong>{{ $complaint->destination ?: '-' }}</strong></div>
            <div><span>Tanggal Resi</span><strong>{{ $complaint->waybill_date?->format('d M Y') ?: '-' }}</strong></div>
            <div><span>Kode Kantor</span><strong>{{ $complaint->office_code ?: '-' }}</strong></div>
            <div><span>Status Terakhir</span><strong>{{ $complaint->last_status ?: '-' }}</strong></div>
            <div><span>Priority</span><strong>{{ $complaint->priority ?: 'Belum dipilih' }}</strong></div>
            <div><span>Batas SLA</span><strong>{{ $complaint->sla_deadline?->format('d M Y, H:i') ?: 'Belum ditetapkan' }}</strong></div>
            <div><span>Rekomendasi 3PL dari CS</span><strong>{{ $complaint->recommendedVendor?->name ? $complaint->recommendedVendor->name.' ('.$complaint->recommendedVendor->code.')' : 'Tidak ada rekomendasi (tiket lama)' }}</strong></div>
            @if($complaint->vendor)<div><span>3PL Final</span><strong>{{ $complaint->vendor->name }} ({{ $complaint->vendor->code }})</strong></div>@endif
            <div class="vm-review-field-wide vm-overview-complaint"><span>Keluhan</span><strong>{{ $complaint->description ?: '-' }}</strong></div>
        </div>
    </section>
    <div class="vm-review-layout">
        <section class="panel vm-review-main">
            <div class="vm-review-panel-heading"><span class="eyebrow">VERIFIKASI &amp; ASSIGNMENT</span><h2>Verifikasi Complaint</h2><p>Periksa informasi CS, lalu tentukan priority, SLA, dan 3PL.</p></div>
            <div class="alert alert-info">Informasi ditampilkan langsung dari data tiket yang tersimpan.</div>
            <form id="vmVerificationForm" method="POST" action="{{ route('complaints.verify', $complaint) }}" data-wcms-confirm="Simpan hasil verifikasi tiket {{ $complaint->ticket_no }}?" data-wcms-confirm-title="Konfirmasi verifikasi" data-wcms-confirm-submit="Ya, Verifikasi">
                @csrf
                <input type="hidden" name="decision" id="vmVerificationDecision" value="accept">
                <div class="vm-review-section">
                    <h3><span>2</span> Klasifikasi Keluhan</h3>
                    <label class="form-label" for="verificationCategory">Jenis Keluhan <span class="text-danger">*</span></label>
                    <select class="form-select" id="verificationCategory" name="category" required>
                        <option value="">Pilih jenis keluhan untuk klasifikasi tiket</option>
                        @if($complaint->category && $complaint->category !== \App\Models\Complaint::UNCLASSIFIED_CATEGORY && !in_array($complaint->category, \App\Models\Complaint::COMPLAINT_TYPES, true))
                            <option value="{{ $complaint->category }}" selected>{{ $complaint->category }} (data lama)</option>
                        @endif
                        @foreach(\App\Models\Complaint::complaintCategoriesForRole(auth()->user()->role) as $category)
                            <option value="{{ $category }}" @selected(old('category', $complaint->category) === $category)>{{ $category }}</option>
                        @endforeach
                    </select>
                    <p class="vm-sla-note"><i class="bi bi-info-circle" aria-hidden="true"></i> Jenis Keluhan ditentukan VM pada tahap Daftar Keluhan.</p>
                </div>
                <div class="vm-review-section">
                    <h3><span>3</span> Pilih Priority &amp; SLA</h3>
                    <div class="vm-choice-label">Priority</div>
                    <div class="vm-priority-options">
                        @foreach(['Low','Medium','High','Critical'] as $priority)
                            @php
                                $slaHours = $slaConfigurations[$priority];
                                $slaDays = (int) ($slaHours / 24);
                            @endphp
                            <label class="vm-priority-option vm-priority-option--{{ strtolower($priority) }}">
                                <input type="radio" name="priority" value="{{ $priority }}" @checked(old('priority', $complaint->priority) === $priority) @if($loop->first) required @endif>
                                <span class="vm-priority-badge">{{ $priority }}</span>
                                <strong class="vm-priority-duration">{{ $slaHours }} Jam <small>({{ $slaDays }} Hari)</small></strong>
                                <small class="vm-priority-description">{{ ['Low' => 'Untuk complaint berurgensi rendah.', 'Medium' => 'Untuk complaint berurgensi sedang.', 'High' => 'Untuk complaint berurgensi tinggi.', 'Critical' => 'Untuk kondisi yang sangat mendesak.'][$priority] }}</small>
                                <span class="vm-choice-indicator" aria-hidden="true"></span>
                            </label>
                        @endforeach
                    </div>
                    <div class="vm-sla-preview mt-3" id="vmSlaPreview" aria-live="polite" data-sla-hours="{{ json_encode($slaConfigurations) }}"></div>
                    <p class="vm-sla-note"><i class="bi bi-clock-history" aria-hidden="true"></i> SLA akan dihitung otomatis berdasarkan waktu assignment.</p>
                </div>
                <div class="vm-review-section">
                    <h3><span>3</span> Pilih 3PL / Vendor</h3>
                    <p class="vendor-mini-intro">Vendor pilihan CS akan digunakan untuk assignment. Daftar ini berasal dari Master Data 3PL.</p>
                    @if(!$vendorReadyForAssignment)
                        <div class="vendor-assignment-warning mb-2" role="alert"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span><strong>{{ $selectedVendor ? 'Vendor pilihan tidak aktif' : 'Vendor pilihan tidak ditemukan' }}</strong> — periksa data vendor pada tiket dan Master Data 3PL sebelum melanjutkan.</span></div>
                    @endif
                    @include('complaints.partials.vendor-mini-grid', ['verificationVendors' => $verificationVendors])
                    @if($selectedVendor && $complaint->recommended_vendor_selected_at)
                        <p class="vendor-mini-attribution">Dipilih oleh {{ $vendorSelectedBy?->name ?: 'petugas CS' }} · {{ $complaint->recommended_vendor_selected_at->format('d M Y, H:i') }} WIB</p>
                    @endif
                </div>
                <div class="vm-review-section">
                    <label for="vmReviewNote" class="vm-choice-label">Catatan VM</label>
                    <textarea id="vmReviewNote" class="form-control vm-review-note" name="note" rows="4" maxlength="5000" placeholder="Masukkan catatan hasil pemeriksaan">{{ old('note') }}</textarea>
                </div>
                <div class="vm-review-actions">
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#vmRejectModal"><i class="bi bi-arrow-return-left me-1"></i>Reject &amp; Kembalikan ke CS</button>
                    <button type="submit" class="btn btn-primary" id="vmAcceptButton" {{ $missingInitialData || !$vendorReadyForAssignment ? 'disabled' : '' }}><i class="bi bi-check2-circle me-1"></i>Accept &amp; Lanjut ke Assignment</button>
                </div>
            </form>
        </section>
        <aside class="vm-review-aside">
            <section class="panel vm-review-side-panel">
                <div class="vm-review-side-heading"><div><h2>Evidence &amp; Lampiran</h2><small>{{ $complaint->evidences->count() }} file</small></div><a href="#evidence-pane" onclick="bootstrap.Tab.getOrCreateInstance(document.querySelector('#evidence-tab')).show()">Lihat Semua</a></div>
                @forelse($complaint->evidences as $evidence)
                    @php
                        $ext = strtolower(pathinfo($evidence->path ?: parse_url($evidence->url ?: '', PHP_URL_PATH), PATHINFO_EXTENSION));
                        $isImage = in_array($ext, ['jpg','jpeg','png','gif','webp']);
                    @endphp
                    <a class="vm-review-evidence" href="{{ $evidence->url ?: route('evidence.preview', $evidence) }}" target="_blank" rel="noopener">
                        @if($isImage)<img src="{{ route('evidence.preview', $evidence) }}" alt="">@else<span class="vm-review-file-icon"><i class="bi bi-file-earmark-text"></i></span>@endif
                        <span><strong>{{ $evidence->title ?: basename($evidence->path ?: $evidence->url) }}</strong><small>{{ $evidence->url ? 'LINK' : strtoupper($ext ?: 'FILE') }} @if($evidence->description) · {{ $evidence->description }}@endif</small></span><i class="bi bi-box-arrow-up-right"></i>
                    </a>
                @empty
                    <p class="text-secondary small mb-0">Belum ada lampiran dari CS.</p>
                @endforelse
            </section>

        </aside>
    </div>
    <div class="modal fade" id="vmRejectModal" tabindex="-1" aria-labelledby="vmRejectModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h2 class="modal-title fs-5" id="vmRejectModalLabel">Kembalikan Complaint ke CS</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body"><label class="form-label" for="vmRejectReason">Alasan Penolakan <span class="text-danger">*</span></label><textarea class="form-control" id="vmRejectReason" rows="4" maxlength="5000" placeholder="Jelaskan data yang perlu diperbaiki" required></textarea><div class="invalid-feedback">Alasan penolakan wajib diisi.</div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button><button type="button" class="btn btn-danger" id="vmConfirmReject">Reject &amp; Kembalikan</button></div></div></div>
    </div>
@endif

<?php if (!$isVmVerification) { ?>
<div class="row g-4 align-items-start complaint-detail-columns {{ $isCsViewer ? 'complaint-detail-columns--cs' : '' }}">
    <div class="col-xl-7">
        <div class="panel complaint-detail-panel">
            <section class="complaint-detail-info-section mb-4">
                <div class="complaint-detail-info-heading">
                    <span class="complaint-detail-info-icon"><i class="bi bi-card-text" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="complaint-detail-info-title">Informasi Tiket</h2>
                        <p class="complaint-detail-info-subtitle">Ringkasan data tiket dan pelanggan.</p>
                    </div>
                </div>
                    <div class="complaint-detail-info-grid">
                        <div class="complaint-detail-info-item"><span>No. Resi Wahana</span><strong>{{ $complaint->waybill_no ?: 'Belum diisi' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>No. Resi 3PL</span><strong>{{ $complaint->third_party_waybill ?: 'Belum diisi' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Nama Agen</span><strong>{{ $complaint->agent_name ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>ID Agen</span><strong>{{ $complaint->agent_id ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Kota Asal Agen</span><strong>{{ $complaint->agent_city ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Tujuan Pengiriman</span><strong>{{ $complaint->destination ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Tanggal Resi Dibuat</span><strong>{{ $complaint->waybill_date?->format('d M Y') ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>PIC</span><strong>{{ $complaint->picUser?->name ?: ($complaint->pic ?: '-') }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Kode Kantor Tujuan</span><strong>{{ $complaint->office_code ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Status Terakhir</span><strong>{{ $complaint->last_status ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Jenis Komplain</span><strong>{{ $complaint->category ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item">
                            <span>Prioritas</span>
                            @php
                                $priority = strtolower($complaint->priority ?: 'none');
                            @endphp
                            <span class="priority-badge priority-{{ $priority }}">{{ $complaint->priority ?: '-' }}</span>
                        </div>
                        <div class="complaint-detail-info-item">
                            <span>Vendor 3PL</span>
                            <strong class="d-flex align-items-center gap-2">
                                @if ($detailVendor?->logoUrl())
                                    <img class="complaint-vendor-detail-logo" src="{{ $detailVendor->logoUrl() }}" alt="Logo {{ $detailVendor->name }}" onerror="this.hidden=true;this.nextElementSibling.hidden=false">
                                    <span class="complaint-vendor-detail-logo complaint-vendor-detail-logo--placeholder" hidden>{{ $detailVendor->name }}</span>
                                @else
                                    <span class="complaint-vendor-detail-logo complaint-vendor-detail-logo--placeholder">{{ $detailVendor?->name ?: 'Belum dipilih' }}</span>
                                @endif
                                <span>{{ $detailVendor?->name ?: '-' }}</span>
                            </strong>
                        </div>
                        <div class="complaint-detail-info-item"><span>Deadline SLA</span><strong>{{ $complaint->sla_deadline ? \Illuminate\Support\Carbon::parse($complaint->sla_deadline)->format('d M Y, H:i') : '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Status SLA</span><strong>{{ $complaint->sla_status ?: ($complaint->sla_deadline ? 'On Track' : 'Belum ditentukan') }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Diinput Oleh</span><strong>{{ $complaint->creator?->name ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item"><span>Tanggal Input</span><strong>{{ $complaint->created_at?->format('d M Y, H:i') ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item complaint-detail-info-wide"><span>Alamat / Lokasi Keluhan</span><strong>{{ $complaint->complaint_location ?: '-' }}</strong></div>
                        <div class="complaint-detail-info-item complaint-detail-info-wide complaint-detail-description"><span>Keluhan</span><strong>{{ $complaint->description ?: '-' }}</strong></div>
                    </div>
            </section>

            <section class="complaint-evidence-section mb-4">
                <div class="complaint-evidence-heading">
                    <span class="complaint-evidence-icon"><i class="bi bi-paperclip" aria-hidden="true"></i></span>
                    <div>
                        <h2 class="complaint-evidence-title">Monitoring dan Bukti</h2>
                        <p class="complaint-evidence-subtitle">Lampiran dan bukti penanganan yang telah diunggah.</p>
                    </div>
                    <span class="complaint-evidence-count">{{ $complaint->evidences->count() }} bukti</span>
                </div>
                <div class="complaint-evidence-list">
                    @forelse ($complaint->evidences as $evidence)
                        @php
                            $evidenceExtension = strtolower(pathinfo($evidence->path ?: parse_url($evidence->url ?: '', PHP_URL_PATH), PATHINFO_EXTENSION));
                            $isImageEvidence = in_array($evidenceExtension, ['jpg', 'jpeg', 'png', 'gif', 'webp']);
                        @endphp
                        <article class="complaint-evidence-card">
                            <div class="complaint-evidence-copy">
                                @if($isImageEvidence)
                                    <a class="complaint-evidence-preview" href="{{ route('evidence.preview', $evidence) }}" target="_blank" rel="noopener" aria-label="Tinjau {{ $evidence->title ?: 'bukti tiket' }}"><img class="complaint-evidence-thumb" src="{{ route('evidence.preview', $evidence) }}" alt="Pratinjau {{ $evidence->title ?: 'bukti tiket' }}"></a>
                                @else
                                    <span class="complaint-evidence-file-icon" aria-hidden="true"><i class="bi bi-file-earmark-text"></i></span>
                                @endif
                                <div class="complaint-evidence-copy-text"><strong>{{ $evidence->title ?: basename($evidence->path ?: $evidence->url) }}</strong><p>{{ $evidence->description ?: 'Lampiran complaint' }}</p><small>{{ $evidence->url ? 'LINK' : strtoupper($evidenceExtension ?: 'FILE') }}@if($isCsViewer) <span aria-hidden="true">·</span> {{ $evidence->user?->name ?: 'Pengguna' }} <span aria-hidden="true">·</span> {{ $evidence->created_at?->format('d M Y, H:i') }}@endif</small></div>
                            </div>
                            <div class="complaint-evidence-actions">
                                <a class="btn btn-sm btn-outline-primary" href="{{ route('evidence.preview', $evidence) }}" target="_blank" rel="noopener"><i class="bi bi-eye me-1"></i>Tinjau</a>
                                <a class="btn btn-sm btn-light" href="{{ route('evidence.download', $evidence) }}"><i class="bi bi-download me-1"></i>Unduh</a>
                            </div>
                        </article>
                    @empty
                        <div class="complaint-evidence-empty"><i class="bi bi-inbox" aria-hidden="true"></i><strong>Belum ada lampiran</strong><span>Bukti penanganan yang diunggah akan muncul di sini.</span></div>
                    @endforelse
                </div>
            </section>
            @if(auth()->user()->role === 'cs' && $complaint->followUps->whereNotNull('issue_type')->isNotEmpty())
                <section class="complaint-detail-followups" aria-labelledby="customer-followup-history-title">
                    <div class="complaint-detail-followups-heading"><div><span class="eyebrow">CUSTOMER CARE</span><h2 id="customer-followup-history-title">Riwayat Follow Up Customer</h2></div><a class="btn btn-outline-primary" href="{{ route('customer-followups.index') }}">Kelola Follow Up</a></div>
                    @foreach($complaint->followUps->whereNotNull('issue_type')->sortByDesc('created_at') as $request)
                        <article class="complaint-detail-followup-item"><div class="complaint-detail-followup-top"><strong>{{ $request->issue_type }}</strong><span class="badge text-bg-info">{{ $request->follow_up_status }}</span></div><p class="complaint-detail-followup-note">{{ $request->issue_details ?: 'Tidak ada keterangan tambahan.' }}</p><small class="text-secondary">Diajukan {{ $request->created_at?->format('d M Y, H:i') }} oleh {{ $request->creator?->name ?: '3PL' }}</small>@if($request->sent_to_vendor_at)<div class="complaint-detail-followup-result"><strong>Hasil komunikasi</strong><p>{{ $request->result ?: '-' }}</p><div><span>Alamat: {{ $request->customer_address ?: '-' }}</span><span>Telepon: {{ $request->customer_phone ?: '-' }}</span></div>@if(filled($request->additional_note))<p class="mb-0">Catatan: {{ $request->additional_note }}</p>@endif</div>@endif</article>
                    @endforeach
                </section>
            @endif

        </div>
    </div>

    <div class="col-xl-5">
        <div class="workflow-card complaint-detail-workflow mb-4" aria-label="Aging per tahap">
            <div class="complaint-detail-workflow-heading">
                <span class="complaint-detail-info-icon"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>
                <div><h2>Aging per Tahap</h2><p>Perjalanan tiket dari verifikasi hingga selesai.</p></div>
            </div>
            @foreach ([
                1 => ['Verifikasi', 'Oleh VM'],
                2 => ['Assignment', 'Oleh VM'],
                3 => ['Penanganan', 'Oleh 3PL'],
                4 => ['Review Hasil', 'Oleh VM'],
                5 => ['Tindak Lanjut', 'Jika diperlukan'],
                6 => ['Ditutup', 'Selesai'],
            ] as $step => $label)
                <div class="workflow-step {{ $currentStep >= $step ? 'active' : '' }}">
                    <div class="workflow-number">{{ $step }}</div>
                    <strong>{{ $label[0] }}</strong>
                    <small>{{ $label[1] }}</small>
                </div>
            @endforeach
        </div>
        <?php if (auth()->user()->role === 'cs' && (int)$complaint->created_by === (int)auth()->id() && $complaint->status === 'Closed') { ?>
            <form class="panel p-3 p-lg-4 mb-3" method="POST" action="{{ route('complaints.satisfaction', $complaint) }}" data-wcms-confirm="Simpan penilaian customer untuk tiket ini?" data-wcms-confirm-title="Simpan penilaian" data-wcms-confirm-submit="Ya, Simpan">
                @csrf
                <h2 class="h5">Kepuasan Customer</h2>
                @if($complaint->customerSatisfaction)<p class="text-secondary">Penilaian tersimpan: {{ $complaint->customerSatisfaction->rating }}/5</p>@endif
                <label class="form-label" for="csat-rating">Nilai customer (1–5)</label>
                <select class="form-select mb-3" id="csat-rating" name="rating" required>
                    <option value="">Pilih nilai</option>
                    @foreach([5,4,3,2,1] as $rating)<option value="{{ $rating }}" @selected((string)old('rating',$complaint->customerSatisfaction?->rating)===(string)$rating)>{{ $rating }} / 5</option>@endforeach
                </select>
                <label class="form-label" for="csat-comment">Catatan</label>
                <textarea class="form-control mb-3" id="csat-comment" name="comment" maxlength="1000" rows="3" placeholder="Catat umpan balik customer">{{ old('comment',$complaint->customerSatisfaction?->comment) }}</textarea>
                <button class="btn btn-outline-primary" type="submit">Simpan Penilaian</button>
            </form>
        <?php } elseif (auth()->user()->role === 'vm' && $complaint->customerSatisfaction) { ?>
            <section class="panel p-3 p-lg-4 mb-3"><h2 class="h5">Kepuasan Customer</h2><strong>{{ $complaint->customerSatisfaction->rating }} / 5</strong>@if($complaint->customerSatisfaction->comment)<p class="text-secondary mt-2 mb-0">{{ $complaint->customerSatisfaction->comment }}</p>@endif</section>
        <?php } ?>
        <?php if (auth()->user()->role === 'vm' && $complaint->status === 'Closed') { ?>
            <form class="panel p-3 p-lg-4 complaint-reopen-form" method="POST" action="{{ route('complaints.reopen', $complaint) }}" data-wcms-confirm="Buka kembali tiket ini dan mulai ulang SLA untuk penanganan baru? Riwayat sebelumnya tetap tersimpan." data-wcms-confirm-title="Buka kembali tiket" data-wcms-confirm-submit="Ya, Buka Kembali">
                @csrf
                <h2 class="h5">Buka Kembali Tiket</h2>
                <p class="text-secondary">Gunakan jika masalah belum selesai setelah Final Close. Riwayat penutupan sebelumnya tetap tersimpan; assignment baru memulai SLA baru.</p>
                <label class="form-label" for="reopen-reason">Alasan dibuka kembali</label>
                <textarea class="form-control mb-3" id="reopen-reason" name="reason" rows="4" maxlength="5000" required placeholder="Jelaskan masalah yang belum terselesaikan">{{ old('reason') }}</textarea>
                <button class="btn btn-warning" type="submit">Buka Kembali</button>
            </form>
        <?php } elseif (auth()->user()->role === 'vm' && in_array($complaint->status, ['New', 'Baru', 'Menunggu Verifikasi'], true) && $complaint->verified_by === null) { ?>
            <section class="panel p-3 p-lg-4 complaint-verification-form">
                <div class="complaint-verification-heading">
                    <span class="complaint-verification-check"><i class="bi bi-search" aria-hidden="true"></i></span>
                    <div>
                        <span class="eyebrow">TAHAP 1 — PEMERIKSAAN DATA</span>
                        <h2>Verifikasi Complaint</h2>
                        <p>Periksa data yang sama dengan Daftar Tiket. Data di sini hanya untuk dibaca.</p>
                    </div>
                </div>
                <div class="alert alert-info" role="status">Informasi ditampilkan langsung dari data tiket yang tersimpan. Field yang belum tersedia ditampilkan sebagai “-”.</div>
                <section class="complaint-verification-section">
                    <div class="complaint-verification-info-grid">
                        <div><span>No. Tiket</span><strong>{{ $complaint->ticket_no }}</strong></div>
                        <div><span>No. Resi Wahana</span><strong>{{ $complaint->waybill_no ?: '-' }}</strong></div>
                        <div><span>No. Resi 3PL</span><strong>{{ $complaint->third_party_waybill ?: '-' }}</strong></div>
                        <div><span>Jenis Komplain</span><strong>{{ $complaint->category ?: '-' }}</strong></div>
                        <div><span>Nama Agen / ID</span><strong>{{ $complaint->agent_name ?: '-' }} / {{ $complaint->agent_id ?: '-' }}</strong></div>
                        <div><span>Kota Asal Agen / Tujuan</span><strong>{{ $complaint->agent_city ?: '-' }} / {{ $complaint->destination ?: '-' }}</strong></div>
                        <div><span>PIC</span><strong>{{ $complaint->picUser?->name ?: ($complaint->pic ?: '-') }}</strong></div>
                        <div><span>Kode Kantor Tujuan</span><strong>{{ $complaint->office_code ?: '-' }}</strong></div>
                        <div><span>Status Terakhir</span><strong>{{ $complaint->last_status ?: '-' }}</strong></div>
                        <div class="complaint-verification-info-wide"><span>Alamat / Lokasi Keluhan</span><strong>{{ $complaint->complaint_location ?: '-' }}</strong></div>
                        <div class="complaint-verification-info-wide"><span>Keluhan</span><strong>{{ $complaint->description ?: '-' }}</strong></div>
                        <div><span>Input Oleh</span><strong>{{ $complaint->creator?->name ?: '-' }}</strong></div>
                        <div><span>Status Verifikasi</span><strong>{{ $complaint->verified_by ? 'Terverifikasi' : 'Menunggu Verifikasi' }}</strong></div>
                    </div>
                </section>
                <section class="complaint-verification-section">
                    <div class="complaint-verification-section-heading"><span><i class="bi bi-paperclip" aria-hidden="true"></i></span><div><strong>Bukti Keluhan</strong><small>{{ $complaint->evidences->count() }} file terkait tiket ini</small></div></div>
                    @forelse ($complaint->evidences as $evidence)
                        <a class="complaint-edit-evidence-item" href="{{ route('evidence.download', $evidence) }}"><i class="bi bi-download" aria-hidden="true"></i> {{ $evidence->title }}</a>
                    @empty
                        <p class="text-secondary mb-0">Belum ada bukti keluhan.</p>
                        @endforelse
                </section>
                    <form class="complaint-verification-actions" method="POST" action="{{ route('complaints.verify', $complaint) }}" data-wcms-confirm="Verifikasi tiket {{ $complaint->ticket_no }} dan lanjutkan ke assignment?" data-wcms-confirm-title="Konfirmasi verifikasi" data-wcms-confirm-submit="Ya, Verifikasi">
                        @csrf
                        <div class="vm-verification-vendor-choice">
                            <div class="mb-3">
                                <label class="form-label" for="verificationCategory">Jenis Keluhan <span class="text-danger">*</span></label>
                                <select class="form-select" id="verificationCategory" name="category" required>
                                    <option value="">Pilih jenis keluhan untuk klasifikasi tiket</option>
                                    @if($complaint->category && $complaint->category !== \App\Models\Complaint::UNCLASSIFIED_CATEGORY && !in_array($complaint->category, \App\Models\Complaint::COMPLAINT_TYPES, true))
                                        <option value="{{ $complaint->category }}" selected>{{ $complaint->category }} (data lama)</option>
                                    @endif
                                    @foreach(\App\Models\Complaint::complaintCategoriesForRole(auth()->user()->role) as $category)
                                        <option value="{{ $category }}" @selected(old('category', $complaint->category) === $category)>{{ $category }}</option>
                                    @endforeach
                                </select>
                                <div class="form-text">Klasifikasi ini ditentukan VM sebelum tiket diverifikasi dan ditugaskan ke 3PL.</div>
                            </div>
                            <div class="vm-assignment-vendor-heading"><strong>Pilihan Vendor untuk Assignment</strong><span>Assignment menggunakan vendor yang tersimpan pada tiket.</span></div>
                            @if(!$vendorReadyForAssignment)
                                <div class="vendor-assignment-warning mb-2" role="alert"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i><span>Vendor tiket tidak aktif atau tidak ditemukan pada Master Data 3PL.</span></div>
                            @endif
                            @include('complaints.partials.vendor-mini-grid', ['verificationVendors' => $verificationVendors])
                        </div>
                        <label class="visually-hidden" for="verificationNote">Catatan VM</label>
                        <input id="verificationNote" class="form-control" name="note" maxlength="5000" placeholder="Catatan VM">
                        <button class="complaint-verification-accept" type="submit" {{ !$vendorReadyForAssignment ? 'disabled' : '' }}><i class="bi bi-check-circle-fill" aria-hidden="true"></i> Verifikasi &amp; Lanjut ke Assignment</button>
                    </form>
            </section>
        <?php } elseif (auth()->user()->role === 'cs' && $complaint->status === 'Perlu Revisi Data') { ?>
            <form class="panel p-4" method="POST" action="{{ route('complaints.revise-data', $complaint) }}" data-wcms-confirm="Kirim revisi data tiket {{ $complaint->ticket_no }} ke VM?" data-wcms-confirm-title="Kirim revisi" data-wcms-confirm-submit="Ya, Kirim Revisi">
                @csrf
                <h4>Revisi Data Complaint</h4>
                <p class="text-muted">Periksa catatan VM, lalu lengkapi data yang diminta sebelum mengirim ulang.</p>
                @if($complaint->source !== 'VM')
                    @foreach ([
                        'waybill_no' => 'No. Resi Wahana', 'agent_name' => 'Nama Agen', 'agent_id' => 'ID Agen',
                        'agent_city' => 'Kota Asal Agen', 'destination' => 'Tujuan Pengiriman', 'waybill_date' => 'Tanggal Resi Dibuat', 'office_code' => 'Kode Kantor Tujuan',
                        'last_status' => 'Status Terakhir',
                    ] as $field => $label)
                        <div class="mb-3"><label class="form-label" for="revise-{{ $field }}">{{ $label }}</label><input id="revise-{{ $field }}" class="form-control" name="{{ $field }}" value="{{ old($field, $field === 'waybill_date' ? $complaint->{$field}?->format('Y-m-d') : $complaint->{$field}) }}" @if($field === 'waybill_date') type="date" @endif required></div>
                    @endforeach
                    <div class="mb-3"><label class="form-label" for="revise-pic">PIC</label><input id="revise-pic" class="form-control" name="pic" value="{{ old('pic',$complaint->pic) }}" maxlength="150" required></div>
                    <div class="mb-3"><label class="form-label" for="revise-category">Jenis Complaint</label><select id="revise-category" class="form-select" name="category" required>@if($complaint->category && !in_array($complaint->category, \App\Models\Complaint::COMPLAINT_TYPES, true))<option value="{{ $complaint->category }}" selected>{{ $complaint->category }} (data lama)</option>@endif @foreach(\App\Models\Complaint::COMPLAINT_TYPES as $category)<option value="{{ $category }}" @selected(old('category',$complaint->category)===$category)>{{ $category }}</option>@endforeach</select></div>
                    <div class="mb-3"><label class="form-label" for="revise-complaint-location">Alamat / Lokasi Keluhan</label><input id="revise-complaint-location" class="form-control" name="complaint_location" value="{{ old('complaint_location', $complaint->complaint_location) }}"></div>
                @else
                    @foreach (['waybill_no' => 'No. Resi Wahana', 'complaint_location' => 'Kota / Alamat Keluhan', 'category' => 'Jenis Complaint'] as $field => $label)
                        <div class="mb-3"><label class="form-label" for="revise-{{ $field }}">{{ $label }}</label><input id="revise-{{ $field }}" class="form-control" name="{{ $field }}" value="{{ old($field, $complaint->{$field}) }}" required></div>
                    @endforeach
                @endif
                <div class="mb-3"><label class="form-label" for="revise-description">Deskripsi Keluhan</label><textarea id="revise-description" class="form-control" name="description" rows="4" required>{{ old('description', $complaint->description) }}</textarea></div>
                <button class="btn btn-primary w-100">Kirim Revisi</button>
            </form>
        <?php } elseif (auth()->user()->role === 'vm' && $complaint->status === 'Siap Assignment') { ?>
            <form class="panel p-4" method="POST" action="{{ route('complaints.assign', $complaint) }}" data-wcms-confirm="Kirim assignment tiket {{ $complaint->ticket_no }} ke vendor terpilih?" data-wcms-confirm-title="Konfirmasi assignment" data-wcms-confirm-submit="Ya, Assign">
                @csrf
                <div class="vm-assignment-card-heading"><span><i class="bi bi-truck" aria-hidden="true"></i></span><div><h4>Assignment ke 3PL</h4><p>Periksa vendor tiket dan prioritas sebelum dikirim untuk ditangani.</p></div></div>
                <p class="text-secondary">Rekomendasi awal CS: <strong>{{ $complaint->recommendedVendor?->name ? $complaint->recommendedVendor->name.' ('.$complaint->recommendedVendor->code.')' : 'Tidak tersedia pada tiket lama' }}</strong></p>
                <div class="vm-assignment-card-grid">
                    <div class="vm-assignment-field">Vendor 3PL
                        @if(!$vendorReadyForAssignment)
                            <small class="text-warning-emphasis">Vendor tiket tidak aktif atau tidak ditemukan pada Master Data 3PL.</small>
                        @endif
                        @include('complaints.partials.vendor-mini-grid', ['verificationVendors' => $verificationVendors])
                        @if($selectedVendor && $complaint->recommended_vendor_selected_at)
                            <small class="vendor-mini-attribution d-block">Dipilih oleh {{ $vendorSelectedBy?->name ?: 'petugas CS' }} · {{ $complaint->recommended_vendor_selected_at->format('d M Y, H:i') }} WIB</small>
                        @endif
                    </div>
                    <label class="vm-assignment-field" for="assignPriority">Prioritas<select class="form-select" id="assignPriority" name="priority" required>@foreach (\App\Models\SlaConfiguration::HOURS_BY_PRIORITY as $priority => $hours)<option value="{{ $priority }}" @selected(old('priority', $complaint->priority) === $priority)>{{ $priority }} — {{ $hours }} Jam ({{ (int) ($hours / 24) }} Hari)</option>@endforeach</select></label>
                    <div class="vm-sla-preview" id="vmSlaPreview" aria-live="polite" data-sla-hours="{{ json_encode($slaConfigurations) }}"></div>
                    <label class="vm-assignment-field vm-assignment-field-wide" for="assignInstruction">Instruksi<textarea class="form-control" id="assignInstruction" name="instruction" rows="3" maxlength="5000" placeholder="Arahan penanganan untuk vendor">{{ old('instruction', $complaint->handling_instruction) }}</textarea></label>
                </div>
                <button class="btn btn-success vm-assignment-submit" type="submit" {{ !$vendorReadyForAssignment ? 'disabled' : '' }}><i class="bi bi-send-check me-2" aria-hidden="true"></i>Kirim Assignment ke 3PL</button>
            </form>
        <?php } elseif (auth()->user()->role === '3pl' && $complaint->status === 'Dalam Penanganan' && !$complaint->accepted_at) { ?>
            <form class="panel p-4" method="POST" action="{{ route('complaints.accept', $complaint) }}">@csrf<h4>Terima Assignment</h4><p>Konfirmasi bahwa komplain ini mulai ditangani.</p><button class="btn btn-primary w-100">Terima Komplain</button></form>
        <?php } elseif (auth()->user()->role === '3pl' && in_array($complaint->status, ['Dalam Penanganan', 'Perlu Revisi', 'Revisi Penanganan']) && $complaint->accepted_at) { ?>
            @php $threeplStatus=$complaint->threepl_status ?: ($complaint->accepted_at ? 'Menunggu Penanganan' : 'Baru'); @endphp
            <form class="panel p-4 mb-4" method="POST" action="{{ route('complaints.threepl-progress',$complaint) }}">@csrf<h4>Status Pekerjaan 3PL: {{ $complaint->simpleStatusForRole('3pl') }}</h4>
                <div class="mb-3"><label class="form-label" for="threeplProgressStatus">Perbarui status</label><select class="form-select" id="threeplProgressStatus" name="status" required>
                    @if(in_array($threeplStatus,['Menunggu Penanganan','Tugas Diterima','Perlu Perbaikan','Perlu Revisi','Menunggu Informasi','Ditunda'],true))<option value="Sedang Ditangani">Dalam Penanganan</option>@endif
                    @if(in_array($threeplStatus,['Menunggu Penanganan','Tugas Diterima','Sedang Ditangani'],true))<option value="Menunggu Informasi">Menunggu Informasi</option><option value="Ditunda">Ditunda</option>@endif
                </select></div>
                <div class="mb-3"><label class="form-label" for="threeplProgressReason">Alasan (wajib untuk menunggu informasi atau menunda)</label><textarea class="form-control" id="threeplProgressReason" name="reason" maxlength="5000">{{ old('reason',$complaint->threepl_status_reason) }}</textarea></div>
                <button class="btn btn-outline-primary w-100">Simpan Status</button>
            </form>
            <?php if ($complaint->threepl_status === 'Sedang Ditangani') { ?>
            <form class="panel p-4 mb-4" method="POST" enctype="multipart/form-data" action="{{ route('complaints.evidence', $complaint) }}">@csrf<input type="hidden" name="method" value="file"><h4>Unggah Bukti Penyelesaian</h4><div class="mb-3"><label class="form-label">Nama bukti</label><input class="form-control" name="title" placeholder="Contoh: Foto paket setelah penanganan" required></div><div class="mb-3"><label class="form-label">File bukti</label><input class="form-control" type="file" name="file" accept="image/*,video/*,.pdf,.doc,.docx" required><small class="text-muted">Foto, video, atau dokumen sampai 50 MB.</small></div><button class="btn btn-outline-primary w-100">Simpan Bukti</button></form>
            <form class="panel p-4" method="POST" action="{{ route('complaints.handling', $complaint) }}" id="legacy3plHandlingForm">@csrf<h4>Hasil Penanganan</h4><p class="text-muted">Pilih hasil penanganan dan lengkapi checklist. Catatan wajib hanya untuk pilihan Lainnya.</p><div class="mb-3"><label class="form-label" for="legacy3plAction">Status / Tindakan Penanganan</label><select class="form-select" name="action" id="legacy3plAction" required><option value="">Pilih tindakan</option>@foreach(\App\Models\Handling::actionOptions() as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach</select></div><div class="mb-3" id="legacy3plNoteField" hidden><label class="form-label" for="legacy3plNote">Catatan Penanganan <b>*</b></label><textarea class="form-control" name="investigation" id="legacy3plNote" maxlength="5000" placeholder="Jelaskan hasil penanganan lainnya"></textarea></div><div class="mb-3"><label class="form-label">Kendala</label><textarea class="form-control" name="obstacle" maxlength="5000"></textarea></div>@foreach(\App\Models\Handling::CHECKLIST_ITEMS as $key => $label)<div class="mb-3"><label class="form-label">{{ $label }}</label><select class="form-select" name="checklist[{{ $key }}]" required><option value="">Pilih hasil</option><option value="done">Sudah dilakukan</option><option value="na">Tidak berlaku</option></select></div>@endforeach<button class="btn btn-success w-100"><i class="bi bi-check-circle me-1"></i>Kirim Hasil ke VM</button></form>
            <?php } ?>
        <?php } elseif ($canVmReviewHandling) { ?>
            <form class="panel p-4 vm-action-panel" id="complaintReviewHandlingForm" method="POST" action="{{ route('complaints.review', $complaint) }}" data-wcms-confirm="Pastikan keputusan review sudah benar sebelum dikirim." data-wcms-confirm-title="Review hasil 3PL">
                @csrf
                <div class="vm-action-panel-heading">
                    <div class="vm-action-panel-icon" aria-hidden="true"><i class="bi bi-lightning-charge-fill"></i></div>
                    <div><h4>Tindakan VM</h4><p>Pilih tindak lanjut untuk tiket ini.</p></div>
                </div>
                <small class="vm-action-panel-help">Catatan keputusan akan tercatat otomatis sesuai pilihan Anda.</small>
                <input type="hidden" name="note" value="Tindak lanjut sesuai keputusan review VM.">
                <div class="vm-action-card-list">
                    <button class="vm-action-card vm-action-card--followup" type="submit" name="decision" value="csinfo" data-review-note="VM meminta CS mengonfirmasi informasi kepada customer.">
                        <span class="vm-action-card-icon" aria-hidden="true"><i class="bi bi-chat-left-text-fill"></i></span>
                        <span class="vm-action-card-copy"><strong>Follow-up Customer</strong><small>Teruskan permintaan kepada CS untuk menghubungi customer.</small></span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </button>
                    <button class="vm-action-card vm-action-card--revise" type="submit" name="decision" value="revise" data-review-note="3PL diminta mengunggah bukti atau melengkapi hasil penanganan.">
                        <span class="vm-action-card-icon" aria-hidden="true"><i class="bi bi-cloud-arrow-up-fill"></i></span>
                        <span class="vm-action-card-copy"><strong>Minta Revisi 3PL</strong><small>Minta vendor melengkapi hasil atau bukti penanganan.</small></span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </button>
                    <button class="vm-action-card vm-action-card--close" type="submit" name="decision" value="close" data-review-note="Hasil penanganan 3PL disetujui dan tiket ditutup oleh VM.">
                        <span class="vm-action-card-icon" aria-hidden="true"><i class="bi bi-check-circle-fill"></i></span>
                        <span class="vm-action-card-copy"><strong>Final Close</strong><small>Setujui hasil penanganan dan tutup complaint.</small></span>
                        <i class="bi bi-arrow-right" aria-hidden="true"></i>
                    </button>
                </div>
            </form>
        <?php } elseif (auth()->user()->role === 'cs' && $complaint->status === 'Menunggu Informasi CS') { ?>
            <form class="panel p-4" method="POST" action="{{ route('complaints.cs-information', $complaint) }}">@csrf<h4>Konfirmasi untuk VM</h4><p class="text-muted">Catat hasil konfirmasi agar tiket kembali ke antrean review VM.</p><div class="mb-3"><label class="form-label">Hasil konfirmasi</label><textarea class="form-control" name="response" maxlength="5000" required></textarea></div><button class="btn btn-primary w-100">Kirim Konfirmasi ke VM</button></form>
        <?php } elseif (auth()->user()->role === 'cs' && $complaint->status === 'Menunggu Follow-up Customer') { ?>
            <form class="panel p-4 complaint-followup-form" method="POST" action="{{ route('complaints.followup', $complaint) }}" enctype="multipart/form-data">@csrf<h4>Follow-up Pelanggan</h4><div class="mb-3"><label class="form-label" for="followupResult">Hasil Follow Up <span class="text-danger">*</span></label><textarea class="form-control" id="followupResult" name="result" rows="4" maxlength="5000" placeholder="Tuliskan hasil komunikasi atau informasi dari customer..." required></textarea></div><div class="mb-3"><label class="form-label" for="followupEvidenceFile">Bukti Follow Up (Opsional)</label><input class="form-control" type="file" id="followupEvidenceFile" name="evidence_file" accept="image/jpeg,image/png,image/webp,application/pdf,.doc,.docx"><div class="form-text">Upload gambar atau dokumen pendukung.</div></div><button class="btn btn-primary w-100">Simpan Follow Up</button></form>
        <?php } elseif (auth()->user()->role === 'vm' && $complaint->source === '3PL' && in_array($complaint->status, ['New','Reopen','Dalam Penanganan','Perlu Revisi','Revisi Penanganan'], true)) { ?>
            <form class="panel p-4 vm-action-panel" method="POST" action="{{ route('complaints.vm-update', $complaint) }}" enctype="multipart/form-data">
                @csrf
                <div class="vm-action-panel-heading"><div class="vm-action-panel-icon" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></div><div><h4>Update Penanganan VM</h4><p>Catat perkembangan tiket 3PL tanpa membuat assignment baru.</p></div></div>
                <div class="mb-3"><label class="form-label" for="vmUpdateAction">Jenis Penanganan</label><select class="form-select" id="vmUpdateAction" name="action" required><option value="">Pilih jenis penanganan</option>@foreach(\App\Models\Handling::THREEPL_HANDLING_TYPES as $action)<option value="{{ $action }}">{{ $action }}</option>@endforeach</select></div>
                <div class="mb-3"><label class="form-label" for="vmUpdateStatus">Status Penanganan</label><select class="form-select" id="vmUpdateStatus" name="progress_status" required><option value="">Pilih status</option>@foreach(\App\Models\Handling::RESULT_OPTIONS as $status)<option value="{{ $status }}">{{ $status }}</option>@endforeach</select></div>
                <div class="mb-3"><label class="form-label" for="vmUpdateNote">Hasil / Catatan Penanganan</label><textarea class="form-control" id="vmUpdateNote" name="progress_note" rows="4" maxlength="5000" required></textarea></div>
                <div class="row g-3"><div class="col-md-6"><label class="form-label">Bukti gambar</label><input class="form-control" type="file" name="evidence_file" accept="image/*,video/*,.pdf"></div><div class="col-md-6"><label class="form-label">Link bukti</label><input class="form-control" type="url" name="evidence_url" placeholder="https://…"></div></div>
                <button class="btn btn-primary w-100 mt-3"><i class="bi bi-save me-1"></i>Simpan Update Penanganan</button>
            </form>
        <?php } elseif (auth()->user()->role === 'vm' && $complaint->status === 'Siap Ditutup') { ?>
            <form class="panel p-4" method="POST" action="{{ route('complaints.close', $complaint) }}">@csrf<h4>Tutup Complaint</h4><div class="mb-3"><textarea class="form-control" name="evaluation" placeholder="Evaluasi" required></textarea></div><div class="mb-3"><textarea class="form-control" name="closing_note" placeholder="Catatan penutupan" required></textarea></div><button class="btn btn-dark w-100">Tutup Case</button></form>
        <?php } else { ?>
            <section class="panel complaint-next-step" aria-labelledby="complaint-next-step-title">
                <div class="complaint-next-step-heading">
                    <span class="complaint-next-step-icon" aria-hidden="true"><i class="bi bi-signpost-2"></i></span>
                    <div><span class="eyebrow">LANGKAH BERIKUTNYA</span><h2 id="complaint-next-step-title">{{ $nextStepGuidance['owner'] === 'Selesai' ? 'Tiket selesai' : 'Menunggu '.$nextStepGuidance['owner'] }}</h2></div>
                </div>
                <p class="complaint-next-step-message">{{ $nextStepGuidance['message'] }}</p>
                <div class="complaint-next-step-status"><span>Status Anda</span><strong>{{ $complaint->statusForRole($viewerRole) }}</strong></div>
                <a class="complaint-next-step-link" href="#complaint-handling-history"><i class="bi bi-clock-history" aria-hidden="true"></i>Lihat riwayat penanganan</a>
            </section>
        <?php } ?>
</div>
</div>
</div>

@if(auth()->user()->role === 'vm' && $complaint->followUps->whereNotNull('issue_type')->isNotEmpty())
<section class="col-12 w-100 complaint-detail-followups" aria-labelledby="vm-customer-followup-title">
    <div class="complaint-detail-followups-heading"><div><span class="eyebrow">CUSTOMER CARE</span><h2 id="vm-customer-followup-title">Update Customer dari CS</h2></div></div>
    @foreach($complaint->followUps->whereNotNull('issue_type')->whereNull('parent_follow_up_id')->sortByDesc('created_at') as $request)
        <article class="complaint-detail-followup-item"><div class="complaint-detail-followup-top"><strong>{{ $request->issue_type }}</strong><span class="badge {{ $request->sent_to_vendor_at ? 'text-bg-success' : 'text-bg-warning' }}">{{ $request->sent_to_vendor_at ? 'Sudah Dikonfirmasi CS' : 'Menunggu Konfirmasi CS' }}</span></div><p class="complaint-detail-followup-note">{{ $request->issue_details ?: '-' }}</p>
            @foreach($request->children->sortByDesc('sent_to_vendor_at') as $result)<div class="complaint-detail-followup-result"><strong>Hasil komunikasi · {{ $result->creator?->name ?: 'CS' }}</strong><p>{{ $result->result ?: '-' }}</p><div><span>Alamat: {{ $result->customer_address ?: '-' }}</span><span>Telepon: {{ $result->customer_phone ?: '-' }}</span></div>@if($result->additional_note)<p class="mb-0">Informasi tambahan: {{ $result->additional_note }}</p>@endif</div>@endforeach
        </article>
    @endforeach
</section>
@endif

<section class="col-12 w-100 complaint-handling-history-section complaint-detail-history-wide" id="complaint-handling-history" aria-labelledby="complaint-handling-history-title">
    <div class="complaint-handling-history-heading">
        <span class="complaint-handling-history-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
        <div>
            <h2 class="complaint-handling-history-title" id="complaint-handling-history-title">Riwayat Penanganan</h2>
            <p class="complaint-handling-history-subtitle">Catatan dan aktivitas dari CS, VM, dan 3PL dalam urutan waktu.</p>
        </div>
        <span class="complaint-handling-history-count">{{ $activityTimeline->count() }} aktivitas</span>
    </div>
    @include('complaints.partials.handling-history', ['complaint' => $complaint, 'timeline' => $activityTimeline])
</section>

<?php } ?>

@push('scripts')
<script>
    (()=>{const action=document.getElementById('legacy3plAction'),note=document.getElementById('legacy3plNote'),field=document.getElementById('legacy3plNoteField');if(!action)return;const update=()=>{const isOther=action.value==='Lainnya';field.hidden=!isOther;note.required=isOther;if(!isOther)note.value='';};action.addEventListener('change',update);update();})();
    (()=>{const form=document.getElementById('complaintReviewHandlingForm');if(!form)return;const note=form.querySelector('input[name="note"]');form.addEventListener('submit',event=>{const reviewNote=event.submitter?.dataset.reviewNote;if(reviewNote)note.value=reviewNote;});})();
document.addEventListener('DOMContentLoaded', () => {
const form = document.getElementById('complaintVerificationForm');
if (!form) return;

const decisionInput = document.getElementById('complaintVerificationDecision');
const waybillInput = document.getElementById('verificationWaybillNo');
const rejectReason = document.getElementById('complaintRejectReason');
const verificationNote = document.getElementById('verificationNote');
const reasonError = document.getElementById('complaintRejectReasonError');
const validationMessage = document.getElementById('complaintVerificationValidation');
const rejectModalElement = document.getElementById('complaintRejectModal');
const rejectModal = bootstrap.Modal.getOrCreateInstance(rejectModalElement);

const clearSelectionValidity = (name) => {
    form.querySelectorAll(`input[name="${name}"]`).forEach((input) => input.setCustomValidity(''));
};

form.querySelectorAll('[data-verification-decision]').forEach((button) => {
    button.addEventListener('click', () => {
        decisionInput.value = button.dataset.verificationDecision;
        validationMessage.textContent = '';

        if (decisionInput.value === 'accept') {
            waybillInput.setCustomValidity(waybillInput.value.trim() ? '' : 'No. Resi Wahana wajib diisi untuk menerima complaint.');
            if (!waybillInput.reportValidity()) return;

            for (const name of ['priority']) {
                const options = [...form.querySelectorAll(`input[name="${name}"]`)];
                const selected = options.some((input) => input.checked);
                clearSelectionValidity(name);
                if (!selected && options.length) {
                    options[0].setCustomValidity('Pilih prioritas complaint.');
                    options[0].reportValidity();
                    return;
                }
            }
        }

        form.requestSubmit();
    });
});

waybillInput.addEventListener('input', () => waybillInput.setCustomValidity(''));
['priority'].forEach((name) => {
    form.querySelectorAll(`input[name="${name}"]`).forEach((input) => {
        input.addEventListener('change', () => clearSelectionValidity(name));
    });
});
document.getElementById('confirmComplaintReject').addEventListener('click', () => {
    const reason = rejectReason.value.trim();
    if (!reason) {
        rejectReason.classList.add('is-invalid');
        reasonError.textContent = 'Masukkan alasan agar CS mengetahui data yang perlu diperbaiki.';
        rejectReason.focus();
        return;
    }

    rejectReason.classList.remove('is-invalid');
    reasonError.textContent = '';
    verificationNote.value = reason;
    decisionInput.value = 'reject';
    rejectModal.hide();
    form.requestSubmit();
});

rejectReason.addEventListener('input', () => {
    if (rejectReason.value.trim()) {
        rejectReason.classList.remove('is-invalid');
        reasonError.textContent = '';
    }
});

@if($errors->has('note'))
    rejectModal.show();
@endif
});
</script>
@endpush

@if($isVmVerification)
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('vmVerificationForm');
    const reason = document.getElementById('vmRejectReason');
    const confirmReject = document.getElementById('vmConfirmReject');
    const decision = document.getElementById('vmVerificationDecision');
    if (!form || !reason || !confirmReject || !decision) return;

    confirmReject.addEventListener('click', () => {
        const value = reason.value.trim();
        if (!value) {
            reason.classList.add('is-invalid');
            reason.focus();
            return;
        }
        reason.classList.remove('is-invalid');
        decision.value = 'reject';
        let rejection = form.querySelector('[name="rejection_reason"]');
        if (!rejection) {
            rejection = document.createElement('input');
            rejection.type = 'hidden';
            rejection.name = 'rejection_reason';
            form.appendChild(rejection);
        }
        rejection.value = value;
        form.noValidate = true;
        form.requestSubmit();
    });

    reason.addEventListener('input', () => reason.classList.remove('is-invalid'));
    form.addEventListener('submit', (event) => {
        if (decision.value === 'accept') {
            if (!form.querySelector('[name="priority"]:checked')) {
                event.preventDefault();
                form.querySelector('[name="priority"]:not(:disabled)')?.focus();
                return;
            }
        }
        const button = document.getElementById('vmAcceptButton');
        if (button && decision.value === 'accept') {
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Memproses...';
        }
        confirmReject.disabled = true;
    });
});
</script>
@endpush
@endif

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const assignmentVendor = document.getElementById('assignVendor');
    const assignmentVendorNote = document.getElementById('assignVendorRecommendationStatus');
    const updateAssignmentVendorNote = function () {
        if (!assignmentVendor || !assignmentVendorNote) return;
        assignmentVendorNote.hidden = !assignmentVendor.dataset.recommendedVendor
            || assignmentVendor.value === assignmentVendor.dataset.recommendedVendor;
        if (!assignmentVendorNote.hidden) assignmentVendorNote.textContent = `VM mengganti rekomendasi CS menjadi ${assignmentVendor.selectedOptions[0]?.textContent.trim()}. 3PL ini akan menerima assignment.`;
    };
    assignmentVendor?.addEventListener('change', updateAssignmentVendorNote);
    updateAssignmentVendorNote();
    const preview = document.getElementById('vmSlaPreview');
    if (preview) {
        const rules = JSON.parse(preview.dataset.slaHours || '{}');
        const updateSlaPreview = function () {
            const selectedPriority = document.querySelector('input[name="priority"]:checked')?.value
                || document.querySelector('select[name="priority"]')?.value;
            const hours = selectedPriority ? rules[selectedPriority] : null;
            preview.textContent = hours ? `SLA: ${hours} Jam` : '';
            preview.hidden = !hours;
        };
        document.querySelectorAll('input[name="priority"], select[name="priority"]').forEach(function (input) {
            input.addEventListener('change', updateSlaPreview);
        });
        updateSlaPreview();
    }

});
</script>
@endpush
