@extends('layout')

@section('content')
@php
    $handlings = $complaint->handlings->where('status', 'Submitted')->sortByDesc('version')->values();
    $latestSubmittedHandling = $handlings->first();
    $canRequestHandlingRevision = $latestSubmittedHandling
        && ! in_array($latestSubmittedHandling->review_status, ['Accepted', 'Revision Requested'], true);
    $vendorEvidence = $complaint->evidences->filter(fn ($evidence) => $evidence->user?->role === '3pl' && (int) $evidence->user?->vendor_id === (int) $complaint->vendor_id)->values();
    $slaAssignment = $complaint->assignments->sortByDesc('assigned_at')->first();
    $reviewActionUrl = route('complaints.review', array_merge(['complaint' => $complaint->id], $monitoringQuery));
    $isDirectThreepl = $complaint->source === '3PL' && $complaint->threeplDetails;
    $remainingSeconds = $complaint->sla_deadline ? (int) now()->diffInSeconds($complaint->sla_deadline, false) : null;
    $statusPresentation = match (true) {
        $complaint->status === 'Menunggu Verifikasi' => [
            'label' => 'Menunggu Verifikasi', 'tone' => 'verification',
            'explanation' => 'Tiket sedang menunggu pemeriksaan data oleh VM.',
            'next' => 'VM memeriksa kelengkapan tiket dan menentukan 3PL.',
        ],
        $complaint->status === 'Siap Assignment' => [
            'label' => 'Menunggu Penanganan 3PL', 'tone' => 'assigned',
            'explanation' => 'Tiket sudah siap diteruskan untuk ditangani oleh 3PL.',
            'next' => '3PL menerima tugas dan mulai memproses complaint.',
        ],
        $complaint->status === 'Dalam Penanganan' && $complaint->accepted_at === null => [
            'label' => 'Menunggu Penanganan 3PL', 'tone' => 'assigned',
            'explanation' => 'Tiket sudah ditugaskan, tetapi 3PL belum menerima tugas penanganan.',
            'next' => '3PL perlu menerima assignment sebelum mulai menangani tiket.',
        ],
        $complaint->status === 'Dalam Penanganan' => [
            'label' => 'Dalam Penanganan 3PL', 'tone' => 'handling',
            'explanation' => '3PL sudah menerima tugas dan sedang menangani complaint.',
            'next' => '3PL mengirim hasil penanganan kepada VM. Bukti dapat dilampirkan jika tersedia.',
        ],
        $complaint->status === 'Diajukan untuk Review VM' => [
            'label' => 'Menunggu Review VM', 'tone' => 'review',
            'explanation' => '3PL sudah mengirim hasil penanganan. Bukti ditampilkan jika tersedia.',
            'next' => 'Pilih tindak lanjut, minta revisi, atau Final Close.',
        ],
        in_array($complaint->status, ['Perlu Revisi', 'Revisi Penanganan'], true) => [
            'label' => 'Perlu Revisi', 'tone' => 'revision',
            'explanation' => 'VM meminta perbaikan hasil penanganan atau bukti 3PL dengan alasan yang tercatat.',
            'next' => '3PL memperbaiki penanganan sesuai alasan revisi lalu mengirim ulang.',
        ],
        $complaint->status === 'Menunggu Follow-up Customer' => [
            'label' => 'Follow-up Customer', 'tone' => 'followup',
            'explanation' => 'CS diminta menghubungi customer untuk mengonfirmasi hasil pengiriman.',
            'next' => 'CS mencatat hasil konfirmasi agar VM dapat melanjutkan review.',
        ],
        $complaint->status === 'Menunggu Informasi CS' => [
            'label' => 'Menunggu Informasi CS', 'tone' => 'followup',
            'explanation' => 'CS diminta melengkapi informasi untuk VM.',
            'next' => 'Setelah CS membalas, VM dapat menentukan tindak lanjut berikutnya.',
        ],
        $complaint->status === 'Siap Ditutup' => [
            'label' => 'Siap Final Close', 'tone' => 'ready',
            'explanation' => 'Penanganan dan persyaratan review telah terpenuhi.',
            'next' => 'VM memeriksa catatan akhir lalu menutup complaint.',
        ],
        $complaint->status === 'Closed' => [
            'label' => 'Closed', 'tone' => 'closed',
            'explanation' => 'Complaint telah ditutup setelah proses penanganan selesai.',
            'next' => 'Tidak ada tindakan lanjutan yang diperlukan.',
        ],
        default => [
            'label' => $complaint->status, 'tone' => 'default',
            'explanation' => 'Status tiket mengikuti proses complaint yang tercatat di sistem.',
            'next' => 'Periksa riwayat penanganan untuk melihat aktivitas terakhir.',
        ],
    };
    $statusPresentation['tone'] = \App\Models\Complaint::statusTone(\App\Models\Complaint::workflowStatusLabel($complaint->status, 'vm'));
    $statusPresentation['label'] = $complaint->status;
    $complaintFields = [
        'Priority' => $complaint->priority ?: '—',
        'Nama Agen' => $complaint->agent_name,
        'ID Agen' => $complaint->agent_id,
        'Kota Asal' => $complaint->agent_city ?: $complaint->origin_city,
        'Kota Tujuan' => $complaint->destination,
        'Lokasi Keluhan' => $complaint->complaint_location,
        'Status Terakhir' => $complaint->last_status,
    ];
    $aging = app(\App\Services\ComplaintAgingService::class)->summarize($complaint);
@endphp

<div class="review-page review-page--mockup">
    <x-ui.page-heading eyebrow="MONITORING AKTIF VM" title="Detail Monitoring Complaint" :description="$statusPresentation['explanation']">
        <a class="review-back-button" href="{{ route('vm.monitoring', $monitoringQuery) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i><span>Kembali ke Monitoring</span></a>
    </x-ui.page-heading>

    @if($errors->any())<div class="alert alert-danger review-alert" role="alert">{{ $errors->first() }}</div>@endif

    <section class="review-ticket-summary review-ticket-summary--bar" aria-label="Informasi tiket utama">
        <div><small>No. Tiket</small><strong>{{ $complaint->ticket_no }}</strong></div>
        <div><small>No. Resi Wahana</small><strong>{{ $complaint->waybill_no ?: '—' }}</strong></div>
        <div><small>No. Resi 3PL</small><strong>{{ $complaint->third_party_waybill ?: '—' }}</strong></div>
        <div><small>Jenis Complaint</small><strong>{{ $isDirectThreepl ? ($complaint->threeplDetails->issue_type ?: '—') : ($complaint->category ?: '—') }}</strong></div>
        <div><small>3PL/Vendor</small><strong>{{ $isDirectThreepl ? ($complaint->threeplDetails->vendor?->name ?: $complaint->vendor?->name ?: '—') : ($complaint->vendor?->name ?: '—') }}</strong></div>
        <div class="review-summary-status"><small>Status proses</small><strong><span class="review-status-badge wcms-status--{{ $statusPresentation['tone'] }}" data-complaint-current-status data-status="{{ $complaint->status }}">{{ $statusPresentation['label'] }}</span></strong><small class="review-status-next">Tahap berikutnya: {{ $statusPresentation['next'] }}</small></div>
        <div class="review-summary-sla"><small>Mulai SLA</small><strong>{{ $slaAssignment?->assigned_at?->format('d M Y, H:i') ?: '—' }}</strong><small>Durasi: {{ $slaAssignment?->sla_hours ? number_format($slaAssignment->sla_hours).' Jam' : '—' }}</small></div>
        <div class="review-summary-sla"><small>Batas SLA</small><strong>@if($complaint->sla_deadline){{ $complaint->sla_deadline->format('d M Y, H:i') }}@else—@endif</strong><small class="review-sla-deadline {{ $remainingSeconds !== null && $remainingSeconds < 0 ? 'is-late' : ($remainingSeconds !== null && $remainingSeconds <= 86400 ? 'is-soon' : '') }}" @if($complaint->sla_deadline) data-sla-deadline="{{ $complaint->sla_deadline->toIso8601String() }}" @endif>@if($remainingSeconds === null)Belum ada deadline @elseif($remainingSeconds < 0)Terlambat {{ max(1, (int) ceil(abs($remainingSeconds) / 3600)) }} jam @elseSisa {{ max(1, (int) ceil($remainingSeconds / 3600)) }} jam @endif</small></div>
    </section>

    <div class="review-workspace review-workspace--mockup">
        <div class="review-board">
            <div class="review-board-main">
                <div class="review-detail-pair">
                    <section class="panel review-panel review-panel--compact" id="review-ticket-info">
                        <h2>Informasi Tiket</h2>
                        <h3 class="review-info-subheading">Informasi Pengiriman</h3>
                        <dl class="review-pair-list">
                            <div><dt>No. Resi Wahana</dt><dd>{{ $complaint->waybill_no }}</dd></div>
                            @if(filled($complaint->third_party_waybill))<div><dt>No. Resi 3PL</dt><dd>{{ $complaint->third_party_waybill }}</dd></div>@endif
                            <div><dt>Nama 3PL</dt><dd>{{ $isDirectThreepl ? ($complaint->threeplDetails->vendor?->name ?: $complaint->vendor?->name ?: '—') : ($complaint->vendor?->name ?: '—') }}</dd></div>
                        </dl>
                        <h3 class="review-info-subheading">Informasi Complaint</h3>
                        <dl class="review-pair-list">
                            <div><dt>Input oleh</dt><dd>{{ $complaint->creator?->name ?: 'Tidak tersedia' }}@if($complaint->creator?->role) ({{ strtoupper($complaint->creator->role) }})@endif</dd></div>
                            <div><dt>PIC CS</dt><dd>{{ $complaint->picUser?->name ?: ($complaint->pic ?: 'Belum ditetapkan') }}</dd></div>
                            <div><dt>Tanggal dibuat</dt><dd>{{ $complaint->created_at?->format('d M Y, H:i') ?: '—' }}</dd></div>
                        </dl>
                        <dl class="review-pair-list">
                            @foreach($complaintFields as $label => $value)
                                @if(filled($value))<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endif
                            @endforeach
                            @if(filled($complaint->description))<div class="review-pair-list-wide"><dt>Deskripsi Complaint</dt><dd>{{ $complaint->description }}</dd></div>@endif
                        </dl>
                    </section>

                </div>

                <section class="panel review-panel review-panel--compact" id="review-evidence">
                    <div class="review-panel-title-row"><h2>Lampiran dari 3PL</h2><span>{{ $vendorEvidence->count() }} bukti</span></div>
                    @if($vendorEvidence->isEmpty())
                        <div class="review-empty-evidence"><i class="bi bi-inbox" aria-hidden="true"></i>Tidak ada bukti terlampir.</div>
                    @else
                        <div class="review-evidence-grid review-evidence-grid--compact">
                            @foreach($vendorEvidence->take(3) as $evidence)
                                @include('complaints.partials.review-evidence-card', ['evidence' => $evidence])
                            @endforeach
                            @if($vendorEvidence->count() > 3)<button type="button" class="review-see-all-card" data-open-all-evidence><i class="bi bi-images" aria-hidden="true"></i>Lihat Semua ({{ $vendorEvidence->count() }})</button>@endif
                        </div>
                        <dialog class="review-evidence-dialog" aria-labelledby="review-evidence-dialog-title">
                            <header><div><small>BUKTI PENANGANAN 3PL</small><h2 id="review-evidence-dialog-title">Semua Bukti ({{ $vendorEvidence->count() }})</h2></div><button type="button" data-close-evidence aria-label="Tutup"><i class="bi bi-x-lg" aria-hidden="true"></i></button></header>
                            <div class="review-evidence-grid review-evidence-grid--compact">
                                @foreach($vendorEvidence as $evidence)@include('complaints.partials.review-evidence-card', ['evidence' => $evidence])@endforeach
                            </div>
                        </dialog>
                    @endif
                </section>

            </div>

            <aside class="review-board-aside">
                <section class="panel review-panel review-panel--compact" aria-labelledby="stage-aging-title">
                    <h2 id="stage-aging-title">Aging per Tahap</h2>
                    <p class="review-muted">Tahap sekarang <strong>{{ $aging['current_label'] }}</strong> · total tercatat <strong>{{ \App\Services\ComplaintAgingService::formatSeconds($aging['total_seconds']) }}</strong></p>
                    <ul class="list-unstyled mb-0">
                        @foreach($aging['stages'] as $stage => $seconds)
                            <li class="d-flex justify-content-between gap-3 py-1"><span>{{ $stage }}</span><strong>{{ \App\Services\ComplaintAgingService::formatSeconds($seconds) }}</strong></li>
                        @endforeach
                    </ul>
                </section>
                <section class="panel review-panel review-panel--compact review-actions-panel" id="review-actions">
                    <h2>Tindakan VM</h2>
                    @if($complaint->status !== 'Closed')
                        <p class="review-action-intro">Pilih tindak lanjut untuk tiket ini.</p>
                        <button class="review-action-card review-action-card--push" type="button" data-open-action="push-3pl">
                            <span class="review-action-icon" aria-hidden="true"><i class="bi bi-send-fill"></i></span>
                            <span><strong>{{ $isDirectThreepl ? 'Follow-up 3PL' : 'Push ke 3PL' }}</strong><small>{{ $isDirectThreepl ? 'Kirim tiket ke vendor yang tersimpan pada tiket.' : 'Tambahkan instruksi atau pengingat untuk vendor.' }}</small></span>
                            <i class="bi bi-arrow-right" aria-hidden="true"></i>
                        </button>
                        <button class="review-action-card review-action-card--followup" type="button" data-open-action="followup"><span class="review-action-icon"><i class="bi bi-chat-left-text" aria-hidden="true"></i></span><span><strong>{{ $isDirectThreepl ? 'Follow-up CS' : 'Follow-up Customer' }}</strong><small>{{ $isDirectThreepl ? 'Teruskan tiket yang sama kepada CS untuk hasil komunikasi.' : 'Minta CS menghubungi customer dan mencatat hasil komunikasi.' }}</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                        <button class="review-action-card review-action-card--accept" type="button" data-open-action="accept"><span class="review-action-icon"><i class="bi bi-check-circle" aria-hidden="true"></i></span><span><strong>{{ $isDirectThreepl ? 'Final Closed' : 'Final Close' }}</strong><small>Tutup complaint dan pindahkan ke Riwayat Keluhan.</small></span><i class="bi bi-chevron-right" aria-hidden="true"></i></button>
                    @else
                        <div class="review-waiting-state"><i class="bi bi-check-circle-fill" aria-hidden="true"></i><span><strong>Complaint sudah ditutup</strong><br>Tidak ada tindakan lanjutan yang diperlukan.</span></div>
                    @endif
                </section>

                <details class="panel review-panel review-panel--compact review-notes-panel review-disclosure" id="review-notes">
                    <summary>Catatan internal VM</summary>
                    <p class="review-notes-help">Catatan keputusan diisi saat memilih tindakan.</p>
                    <form method="post" action="{{ route('complaints.vm-note', $complaint) }}" data-vm-note-form data-wcms-confirm="Simpan catatan internal VM?" data-wcms-confirm-title="Simpan catatan" data-wcms-confirm-submit="Ya, Simpan">
                        @csrf @method('PUT')
                        <label class="visually-hidden" for="vm-review-note">Catatan VM</label>
                        <textarea class="form-control review-note-input" id="vm-review-note" name="review_note" rows="6" maxlength="5000" placeholder="Tambahkan catatan review atau informasi tambahan...">{{ old('review_note', $complaint->review_note) }}</textarea>
                        <small class="review-note-counter"><span data-note-count>{{ mb_strlen(old('review_note', $complaint->review_note ?? '')) }}</span>/5000</small>
                        <div class="review-note-actions"><a class="btn btn-outline-primary" href="{{ route('vm.monitoring', $monitoringQuery) }}">Tutup</a><button class="btn btn-primary"><i class="bi bi-save2 me-1" aria-hidden="true"></i>Simpan</button></div>
                    </form>
                </details>
            </aside>
        </div>
    </div>
    <section class="complaint-handling-history-section complaint-detail-history-wide review-handling-history-wide" aria-labelledby="review-handling-history-title">
        <div class="complaint-handling-history-heading">
            <span class="complaint-handling-history-icon"><i class="bi bi-clock-history" aria-hidden="true"></i></span>
            <div><h2 class="complaint-handling-history-title" id="review-handling-history-title">Riwayat Penanganan</h2><p class="complaint-handling-history-subtitle">Aktivitas CS, VM, dan 3PL tersusun berdasarkan waktu.</p></div>
            <span class="complaint-handling-history-count">{{ $activityTimeline->count() }} aktivitas</span>
        </div>
        @include('complaints.partials.handling-history', ['complaint' => $complaint, 'timeline' => $activityTimeline])
    </section>
</div>

@if($canRequestHandlingRevision)<dialog class="review-action-dialog" data-action-dialog="revise" aria-labelledby="revision-dialog-title">
    <form method="post" action="{{ $reviewActionUrl }}" data-review-task-form data-wcms-confirm="Simpan dan kirim tindakan ini?">
        @csrf<input type="hidden" name="decision" value="revise">
        <header><div><small>DIKIRIM KE 3PL {{ $complaint->vendor?->name }}</small><h2 id="revision-dialog-title">Minta Revisi 3PL</h2></div><button type="button" data-close-action aria-label="Tutup"><i class="bi bi-x-lg"></i></button></header>
        <p>No. Tiket <strong>{{ $complaint->ticket_no }}</strong></p>
        <label for="revision-reason">Alasan Revisi <span class="text-danger">*</span></label>
        <textarea class="form-control" id="revision-reason" name="note" rows="4" maxlength="5000" required placeholder="Jelaskan bagian hasil atau bukti yang perlu diperbaiki.">{{ old('note') }}</textarea>
        <footer><button type="button" class="btn btn-outline-primary" data-close-action>Batal</button><button type="submit" class="btn btn-warning">Kirim ke 3PL</button></footer>
    </form>
</dialog>@endif
<dialog class="review-action-dialog" data-action-dialog="push-3pl" aria-labelledby="push-3pl-dialog-title">
    <form method="post" action="{{ route('complaints.push-3pl', $complaint) }}" data-wcms-confirm="Kirim instruksi atau pengingat ini kepada 3PL?" data-wcms-confirm-title="Push ke 3PL" data-wcms-confirm-submit="Ya, Kirim ke 3PL">
        @csrf
        <header><div><small>TUGAS UNTUK 3PL {{ $complaint->vendor?->name }}</small><h2 id="push-3pl-dialog-title">Push ke 3PL</h2></div><button type="button" data-close-action aria-label="Tutup"><i class="bi bi-x-lg"></i></button></header>
        <p>No. Tiket <strong>{{ $complaint->ticket_no }}</strong></p>
        <label for="review-push-instruction">Instruksi atau pengingat untuk 3PL <span class="text-danger">*</span></label>
        <textarea class="form-control" id="review-push-instruction" name="instruction" rows="4" maxlength="5000" required placeholder="Tuliskan instruksi atau pengingat untuk vendor."></textarea>
        <footer><button type="button" class="btn btn-outline-primary" data-close-action>Batal</button><button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Kirim ke 3PL</button></footer>
    </form>
</dialog>
<dialog class="review-action-dialog" data-action-dialog="followup" aria-labelledby="cs-info-dialog-title">
    <form method="post" action="{{ $reviewActionUrl }}" data-review-task-form data-wcms-confirm="Kirim permintaan informasi kepada CS?">
        @csrf<input type="hidden" name="decision" value="{{ $isDirectThreepl ? 'csinfo' : 'followup' }}">
        <header><div><small>TUGAS UNTUK CS</small><h2 id="cs-info-dialog-title">{{ $isDirectThreepl ? 'Follow-up CS' : 'Follow-up Customer' }}</h2></div><button type="button" data-close-action aria-label="Tutup"><i class="bi bi-x-lg"></i></button></header>
        <p>No. Tiket <strong>{{ $complaint->ticket_no }}</strong></p>
        <label for="cs-information-note">Catatan untuk CS <span class="text-danger">*</span></label>
        <textarea class="form-control" id="cs-information-note" name="note" rows="4" maxlength="5000" required placeholder="Tuliskan hal yang perlu ditanyakan kepada customer.">{{ old('note') }}</textarea>
        <footer><button type="button" class="btn btn-outline-primary" data-close-action>Batal</button><button type="submit" class="btn btn-primary">Kirim ke CS</button></footer>
    </form>
</dialog>
<dialog class="review-action-dialog" data-action-dialog="accept" aria-labelledby="accept-handling-dialog-title">
    <form method="post" action="{{ $reviewActionUrl }}" data-review-task-form data-wcms-confirm="Simpan dan kirim tindakan ini?">
        @csrf<input type="hidden" name="decision" value="close">
        <header><div><small>HASIL PENANGANAN 3PL</small><h2 id="accept-handling-dialog-title">Final Close</h2></div><button type="button" data-close-action aria-label="Tutup"><i class="bi bi-x-lg"></i></button></header>
        <p>No. Tiket <strong>{{ $complaint->ticket_no }}</strong>. Setelah dikonfirmasi, tiket ditutup dan dipindahkan ke riwayat.</p>
        <label for="accept-handling-note">Catatan review <span class="text-danger">*</span></label>
        <textarea class="form-control" id="accept-handling-note" name="note" rows="4" maxlength="5000" required placeholder="Catat alasan hasil penanganan diterima.">{{ old('note') }}</textarea>
        <footer><button type="button" class="btn btn-outline-primary" data-close-action>Batal</button><button type="submit" class="btn btn-success">Konfirmasi Final Close</button></footer>
    </form>
</dialog>


<script>
    const reviewNote = document.querySelector('#vm-review-note');
    const noteCounter = document.querySelector('[data-note-count]');
    reviewNote?.addEventListener('input', () => { reviewNote.setCustomValidity(''); if (noteCounter) noteCounter.textContent = reviewNote.value.length; });
    document.querySelectorAll('[data-open-action]').forEach((button) => button.addEventListener('click', () => document.querySelector(`[data-action-dialog="${button.dataset.openAction}"]`)?.showModal()));
    document.querySelectorAll('[data-close-action]').forEach((button) => button.addEventListener('click', () => button.closest('dialog')?.close()));
    document.querySelectorAll('[data-review-task-form]').forEach((form) => form.addEventListener('submit', (event) => {
        const decision = form.querySelector('[name="decision"]').value;
        form.dataset.wcmsConfirm = decision === 'revise' ? 'Kirim alasan revisi kepada 3PL?' : (decision === 'close' ? 'Setujui hasil dan tutup tiket?' : 'Simpan instruksi dan kirim kepada CS?');
        form.dataset.wcmsConfirmTitle = decision === 'revise' ? 'Minta revisi' : (decision === 'close' ? 'Setujui dan tutup tiket' : 'Kirim tugas ke CS');
        form.dataset.wcmsConfirmSubmit = decision === 'revise' ? 'Ya, Kirim Revisi' : (decision === 'close' ? 'Ya, Tutup Tiket' : 'Ya, Kirim Tugas');
    }));

    const evidenceDialog = document.querySelector('.review-evidence-dialog');
    document.querySelector('[data-open-all-evidence]')?.addEventListener('click', () => evidenceDialog?.showModal());
    evidenceDialog?.querySelector('[data-close-evidence]')?.addEventListener('click', () => evidenceDialog.close());
    evidenceDialog?.addEventListener('click', (event) => { if (event.target === evidenceDialog) evidenceDialog.close(); });
</script>
@endsection
