@extends('layout')
@section('content')
<div class="customer-followups-page">
    <header class="followups-page-header">
        <div><span class="followups-page-eyebrow">CUSTOMER CARE</span><h1>Follow Up Customer</h1><p>{{ auth()->user()->role === 'cs' ? 'Konfirmasi permintaan informasi customer dari 3PL.' : 'Pantau permintaan dan hasil konfirmasi customer untuk tiket 3PL.' }}</p></div>
    </header>
    @if(session('ok'))<div class="alert alert-success" role="status">{{ session('ok') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

    <form method="get" class="card border-0 shadow-sm p-3 p-md-4 mb-3 followups-filter" aria-label="Cari follow up customer">
        <div class="followups-filter-grid followups-filter-grid--compact">
            <div><label class="form-label" for="followup-search">Nomor tiket atau resi Wahana</label><input class="form-control" id="followup-search" name="search" value="{{ request('search') }}" placeholder="Cari nomor tiket atau resi"></div>
            <div class="followups-filter-action"><button class="btn btn-outline-primary" type="submit"><i class="bi bi-search me-1" aria-hidden="true"></i>Cari</button>@if(request()->filled('search'))<a class="btn btn-link" href="{{ route('customer-followups.index') }}">Reset</a>@endif</div>
        </div>
    </form>

    @if(auth()->user()->role === 'cs')
    @php
        if (! class_exists('IlluminateSupportStr')) {
            class_alias(\Illuminate\Support\Str::class, 'IlluminateSupportStr');
        }
    @endphp
    <section class="card border-0 shadow-sm followups-table-card mb-4" aria-labelledby="followup-vm-title">
        <div class="p-3 p-md-4 border-bottom"><h2 class="h5 mb-1" id="followup-vm-title">Follow Up dari VM</h2><p class="text-secondary mb-0">Tiket yang diminta VM untuk dikonfirmasi kepada customer.</p></div>
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 followups-table followups-table--cs"><thead><tr><th>No.</th><th>Nomor Tiket</th><th>Nomor Resi Wahana</th><th>Nama 3PL</th><th>Jenis Keluhan</th><th>Tanggal Permintaan Follow Up</th><th>Hasil Komunikasi</th><th>Bukti Follow Up</th><th>Aksi</th></tr></thead><tbody>
            @forelse($vmFollowUps as $index=>$complaint)
                @php($vmResult=$complaint->followUps->where('follow_up_source','VM')->whereNotNull('parent_follow_up_id')->sortByDesc('contacted_at')->first())
                @php($evidence=$complaint->evidences->sortByDesc('created_at')->first())
                @php($vmResultText = trim((string) ($vmResult?->result ?: $complaint->follow_up_result ?: 'Belum diisi')))
                <tr><td>{{ $vmFollowUps->firstItem()+$index }}</td><td><strong>{{ $complaint->ticket_no }}</strong></td><td>{{ $complaint->waybill_no ?: '—' }}</td><td>{{ $complaint->vendor?->name ?: '—' }}</td><td>{{ $complaint->category ?: '—' }}</td><td>{{ $complaint->followUps->where('follow_up_source','VM')->whereNull('parent_follow_up_id')->sortByDesc('created_at')->first()?->created_at?->format('d M Y, H:i') ?: $complaint->updated_at?->format('d M Y, H:i') }}</td><td>{{ IlluminateSupportStr::limit($vmResult?->result ?: $complaint->follow_up_result ?: 'Belum diisi', 100) }}</td><td>@if($evidence)<a href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener">{{ $evidence->url ? 'Buka tautan' : 'Lihat bukti' }}</a>@else—@endif</td><td><a class="btn btn-primary btn-sm" href="{{ route('complaints.show',$complaint) }}"><i class="bi bi-telephone me-1" aria-hidden="true"></i>Follow Up</a></td></tr>
            @empty<tr><td colspan="9"><div class="followups-empty"><i class="bi bi-inbox" aria-hidden="true"></i><strong>Tidak ada follow-up dari VM</strong><span>Permintaan VM yang membutuhkan konfirmasi customer akan tampil di sini.</span></div></td></tr>@endforelse
        </tbody></table></div>
        @if($vmFollowUps->hasPages())<div class="d-flex justify-content-end p-3">{{ $vmFollowUps->links('pagination::bootstrap-5') }}</div>@endif
    </section>
    <div class="mb-3"><h2 class="h5 mb-1">Follow Up dari 3PL</h2><p class="text-secondary mb-0">Tiket dari proses 3PL yang membutuhkan tindak lanjut kepada customer.</p></div>
    @endif

    <section class="card border-0 shadow-sm followups-table-card" aria-label="Daftar permintaan follow-up customer">
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 followups-table {{ auth()->user()->role === 'cs' ? 'followups-table--cs' : 'followups-table--3pl' }}">
            @if(auth()->user()->role === 'cs')
            <colgroup><col class="col-number"><col class="col-ticket"><col class="col-waybill"><col class="col-vendor"><col class="col-request"><col class="col-date"><col class="col-status"><col class="col-action"></colgroup><thead><tr><th>No.</th><th>No. Tiket</th><th>No. Resi Wahana</th><th>Nama 3PL</th><th>Permintaan Follow-up</th><th>Tanggal Permintaan</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse($followUps as $index=>$followUp)@php($complaint=$followUp->complaint)@php($result=$followUp->children->where('status','Completed')->sortByDesc('contacted_at')->first())
                <tr><td>{{ $followUps->firstItem()+$index }}</td><td><strong>{{ $complaint->ticket_no }}</strong></td><td>{{ $complaint->waybill_no ?: '—' }}</td><td>{{ $complaint->vendor?->name ?: '—' }}</td><td class="followups-request-cell"><strong>{{ $followUp->issue_type }}</strong><span title="{{ $followUp->issue_details ?: $followUp->result }}">{{ \Illuminate\Support\Str::limit($followUp->issue_details ?: $followUp->result, 120) }}</span></td><td><time datetime="{{ $followUp->created_at?->toIso8601String() }}">{{ $followUp->created_at?->format('d M Y, H:i') ?: '—' }}</time></td><td><span class="badge {{ $result ? 'text-bg-success' : 'text-bg-warning' }}">{{ $result ? 'Sudah Dikonfirmasi CS' : 'Menunggu Konfirmasi CS' }}</span></td><td><button class="btn btn-sm {{ $result ? 'btn-outline-primary' : 'btn-primary' }}" type="button" data-bs-toggle="modal" data-bs-target="#customerFollowupModal" data-followup-id="{{ $followUp->id }}" data-ticket-no="{{ $complaint->ticket_no }}" data-waybill="{{ $complaint->waybill_no ?: '—' }}" data-vendor="{{ $complaint->vendor?->name ?: '—' }}" data-request-type="{{ $followUp->issue_type }}" data-request-details="{{ $followUp->issue_details ?: $followUp->result }}" data-request-date="{{ $followUp->created_at?->format('d M Y, H:i') }}" data-result-status="{{ $result?->follow_up_status }}" data-result="{{ $result?->result }}" data-additional-note="{{ $result?->additional_note }}" data-result-date="{{ $result?->sent_to_vendor_at?->format('d M Y, H:i') }}" data-cs-name="{{ $result?->creator?->name }}"><i class="bi bi-{{ $result ? 'eye' : 'clipboard-check' }} me-1" aria-hidden="true"></i>{{ $result ? 'Detail' : 'Review' }}</button></td></tr>
                @empty<tr><td colspan="8"><div class="followups-empty"><i class="bi bi-inbox" aria-hidden="true"></i><strong>Tidak ada permintaan follow-up</strong><span>Permintaan 3PL yang ditujukan kepada Anda akan tampil di sini.</span></div></td></tr>@endforelse
            </tbody>
            @else
            <colgroup><col class="col-number"><col class="col-ticket"><col class="col-waybill"><col class="col-category"><col class="col-request"><col class="col-date"><col class="col-status"><col class="col-action"></colgroup><thead><tr><th>No.</th><th>No. Tiket</th><th>No. Resi Wahana</th><th>Jenis Kendala</th><th>Permintaan Follow-up</th><th>Tanggal Permintaan</th><th>Status Follow-up</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse($followUps as $index=>$followUp)@php($complaint=$followUp->complaint)@php($result=$followUp->children->where('status','Completed')->sortByDesc('contacted_at')->first())
                <tr><td>{{ $followUps->firstItem()+$index }}</td><td><a class="fw-semibold text-decoration-none" href="{{ route('3pl.handling.show',$complaint) }}">{{ $complaint->ticket_no }}</a></td><td>{{ $complaint->waybill_no ?: '—' }}</td><td>{{ $complaint->category ?: '—' }}</td><td class="followups-request-cell"><strong>{{ $followUp->issue_type }}</strong><span>{{ \Illuminate\Support\Str::limit($followUp->issue_details ?: $followUp->result, 100) }}</span></td><td>{{ $followUp->created_at?->format('d M Y, H:i') ?: '—' }}</td><td><span class="badge {{ $result ? 'text-bg-success' : 'text-bg-warning' }}">{{ $result ? 'Sudah Dikonfirmasi CS' : 'Menunggu Konfirmasi CS' }}</span></td><td>@if($result)<button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="modal" data-bs-target="#threeplFollowupDetailModal" data-ticket-no="{{ $complaint->ticket_no }}" data-waybill="{{ $complaint->waybill_no ?: '—' }}" data-vendor="{{ $complaint->vendor?->name ?: '—' }}" data-request-type="{{ $followUp->issue_type }}" data-request-details="{{ $followUp->issue_details ?: $followUp->result }}" data-request-date="{{ $followUp->created_at?->format('d M Y, H:i') }}" data-cs-name="{{ $result->creator?->name ?: 'CS' }}" data-result-status="{{ $result->follow_up_status }}" data-result="{{ $result->result }}" data-additional-note="{{ $result->additional_note }}" data-result-date="{{ $result->sent_to_vendor_at?->format('d M Y, H:i') }}">Detail</button>@else<span class="text-secondary">—</span>@endif</td></tr>
                @empty<tr><td colspan="7"><div class="followups-empty"><i class="bi bi-inbox" aria-hidden="true"></i><strong>Belum ada permintaan follow-up</strong><span>Permintaan yang terhubung dengan tiket 3PL akan muncul di sini.</span></div></td></tr>@endforelse
            </tbody>
            @endif
        </table></div>
        @if($followUps->hasPages())<div class="d-flex justify-content-end p-3">{{ $followUps->links('pagination::bootstrap-5') }}</div>@endif
    </section>

    @if(auth()->user()->role === 'cs')
    <div class="modal fade" id="customerFollowupModal" tabindex="-1" aria-labelledby="customerFollowupModalTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content border-0 shadow"><form id="customerFollowupForm" method="post" enctype="multipart/form-data" action="{{ old('followup_id') ? url('/customer-follow-ups/'.old('followup_id')) : '' }}" novalidate>@csrf @method('PUT')<input type="hidden" name="followup_id" value="{{ old('followup_id') }}"><input type="hidden" name="submission_token" value="{{ old('submission_token', (string) \Illuminate\Support\Str::uuid()) }}"><input type="hidden" name="additional_note" value="">
        <div class="modal-header"><div><span class="followups-kicker">FOLLOW UP CUSTOMER</span><h2 class="modal-title h5 mb-0" id="customerFollowupModalTitle">Hasil Komunikasi</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body"><span class="visually-hidden" id="followupModalTicket"></span><span class="visually-hidden" id="followupModalWaybill"></span><span class="visually-hidden" id="followupModalVendor"></span><span class="visually-hidden" id="followupModalRequestDate"></span><span class="visually-hidden" id="followupModalRequestType"></span><span class="visually-hidden" id="followupModalRequestDetails"></span><div id="followupModalEvidence" class="d-none"><div id="followupModalEvidenceItems"></div></div><div id="followupFormFields" class="followups-form-stack">
             <div class="mb-3"><label class="form-label" for="followupModalResult">Hasil Komunikasi <span class="text-danger">*</span></label><textarea class="form-control" name="result" id="followupModalResult" rows="6" maxlength="5000" placeholder="Tuliskan hasil komunikasi dengan customer...">{{ old('result') }}</textarea><div class="invalid-feedback">Hasil komunikasi wajib diisi.</div></div>
             <div class="mb-0"><label class="form-label" for="followupEvidenceFile">Upload Bukti <span class="text-secondary fw-normal">(Opsional)</span></label><label class="followup-file-upload" for="followupEvidenceFile"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i><span id="followupEvidenceLabel">Pilih file bukti</span><small>JPG, JPEG, PNG, atau PDF · Maks. 10 MB</small></label><input class="visually-hidden" type="file" name="evidence_file" id="followupEvidenceFile" accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"><div class="form-text" id="followupEvidenceHelp">Bukti opsional, tidak wajib diunggah.</div></div></div>
             <div id="followupReadOnlyResult" class="followups-result-card d-none"><strong>Hasil komunikasi sudah tersimpan</strong><span class="visually-hidden" id="followupReadOnlyCs"></span><span class="visually-hidden" id="followupReadOnlyStatus"></span><span class="visually-hidden" id="followupReadOnlyDate"></span><p id="followupReadOnlyText" class="mt-2 mb-0" style="white-space:pre-line"></p><span class="visually-hidden" id="followupReadOnlyNoteWrap"><span id="followupReadOnlyNote"></span></span></div>
        </div><div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Batal</button><button class="btn btn-primary" type="submit" id="followupCompleteButton"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Simpan</button></div>
    </form></div></div></div>
    @else
    <div class="modal fade" id="threeplFollowupDetailModal" tabindex="-1" aria-labelledby="threeplFollowupDetailTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content border-0 shadow"><div class="modal-header"><div><span class="followups-kicker">DETAIL FOLLOW UP</span><h2 class="modal-title h5 mb-0" id="threeplFollowupDetailTitle">Hasil Konfirmasi Customer</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div><div class="modal-body"><div class="followups-modal-ticket mb-3"><strong id="detailTicket"></strong><span id="detailWaybill"></span><span id="detailVendor"></span><small id="detailRequestDate"></small><b id="detailRequestType"></b><p id="detailRequest" class="mb-0"></p></div><div class="border rounded p-3"><div class="d-flex flex-wrap justify-content-between gap-2"><strong id="detailCsName"></strong><span id="detailStatus" class="badge text-bg-success"></span></div><small id="detailResultDate" class="text-secondary"></small><p id="detailResult" class="mt-3 mb-0" style="white-space:pre-line"></p><div id="detailNoteWrap" class="border-top mt-3 pt-3 d-none"><strong class="d-block mb-1">Bukti Tambahan</strong><p id="detailNote" class="mb-0" style="white-space:pre-line"></p></div></div></div><div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Tutup</button></div></div></div></div>
    @endif
</div>
@push('scripts')
<script>
(()=>{
 const csModal=document.getElementById('customerFollowupModal');
 if(csModal){
  const form=document.getElementById('customerFollowupForm'), status=document.getElementById('followupModalStatus'), result=document.getElementById('followupModalResult'), button=document.getElementById('followupCompleteButton'), fields=document.getElementById('followupFormFields'), readOnly=document.getElementById('followupReadOnlyResult');
  status?.closest('.mb-3')?.remove();
  const sync=()=>{result.required=true;};
  csModal.addEventListener('show.bs.modal',event=>{const b=event.relatedTarget;if(!b)return;form.action='/customer-follow-ups/'+encodeURIComponent(b.dataset.followupId);form.querySelector('[name="followup_id"]').value=b.dataset.followupId;form.querySelector('[name="submission_token"]').value=window.crypto?.randomUUID?.()||'{{ (string) \Illuminate\Support\Str::uuid() }}';document.getElementById('followupModalTicket').textContent=b.dataset.ticketNo||'';document.getElementById('followupModalWaybill').textContent='Resi Wahana: '+(b.dataset.waybill||'—');document.getElementById('followupModalVendor').textContent='3PL: '+(b.dataset.vendor||'—');document.getElementById('followupModalRequestDate').textContent='Permintaan diterima: '+(b.dataset.requestDate||'—');document.getElementById('followupModalRequestType').textContent=b.dataset.requestType||'';document.getElementById('followupModalRequestDetails').textContent=b.dataset.requestDetails||'';form.querySelector('[name="result"]').value='';form.querySelector('[name="additional_note"]').value='';form.classList.remove('was-validated');const completed=Boolean(b.dataset.resultStatus);fields.classList.toggle('d-none',completed);readOnly.classList.toggle('d-none',!completed);button.classList.toggle('d-none',completed);if(completed){document.getElementById('followupReadOnlyCs').textContent=b.dataset.csName||'CS';document.getElementById('followupReadOnlyStatus').className='badge '+(b.dataset.resultStatus==='Berhasil Dikonfirmasi'?'text-bg-success':'text-bg-warning');document.getElementById('followupReadOnlyStatus').textContent=b.dataset.resultStatus;document.getElementById('followupReadOnlyDate').textContent='Dikirim '+(b.dataset.resultDate||'?');document.getElementById('followupReadOnlyText').textContent=b.dataset.result||'';const noteWrap=document.getElementById('followupReadOnlyNoteWrap');noteWrap.classList.toggle('d-none',!b.dataset.additionalNote);document.getElementById('followupReadOnlyNote').textContent=b.dataset.additionalNote||'';}sync();});
  csModal.addEventListener('show.bs.modal',event=>{const encoded=event.relatedTarget?.dataset.evidence||'';const wrap=document.getElementById('followupModalEvidence');const list=document.getElementById('followupModalEvidenceItems');list.replaceChildren();try{const items=JSON.parse(atob(encoded));items.forEach(item=>{const link=document.createElement('a');link.href=item.url||'#';link.target='_blank';link.rel='noopener';link.textContent=item.title||'Bukti pendukung';list.append(link);});wrap.classList.toggle('d-none',!items.length);}catch(_){wrap.classList.add('d-none');}});
  form.addEventListener('submit',event=>{sync();if(!form.checkValidity()){event.preventDefault();event.stopPropagation();form.classList.add('was-validated');form.querySelector(':invalid')?.focus();return;}button.disabled=true;button.innerHTML='<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Mengirim…';});
  @if($errors->any() && old('submission_token'))if(window.bootstrap)new bootstrap.Modal(csModal).show();@endif
 }
 const detailModal=document.getElementById('threeplFollowupDetailModal');detailModal?.addEventListener('show.bs.modal',event=>{const d=event.relatedTarget?.dataset;if(!d)return;const fields={detailTicket:d.ticketNo,detailWaybill:'Resi Wahana: '+(d.waybill||'—'),detailVendor:'3PL: '+(d.vendor||'—'),detailRequestDate:'Permintaan diterima: '+(d.requestDate||'—'),detailRequestType:d.requestType,detailRequest:d.requestDetails,detailCsName:d.csName||'CS',detailStatus:d.resultStatus,detailResultDate:'Dikirim '+(d.resultDate||'—'),detailResult:d.result};for(const [id,value] of Object.entries(fields))document.getElementById(id).textContent=value||'';document.getElementById('detailStatus').className='badge '+(d.resultStatus==='Berhasil Dikonfirmasi'?'text-bg-success':'text-bg-warning');const wrap=document.getElementById('detailNoteWrap');wrap.classList.toggle('d-none',!d.additionalNote);document.getElementById('detailNote').textContent=d.additionalNote||'';});
})();
</script>
@endpush
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const file = document.getElementById('followupEvidenceFile');
    const label = document.getElementById('followupEvidenceLabel');
    const help = document.getElementById('followupEvidenceHelp');
    document.getElementById('customerFollowupModal')?.addEventListener('show.bs.modal', () => {
        if (file) file.value = '';
        if (label) label.textContent = 'Pilih file bukti';
        if (help) help.textContent = 'Bukti opsional, tidak wajib diunggah.';
    });
    file?.addEventListener('change', () => {
        const selected = file.files?.[0];
        if (selected) {
            if (label) label.textContent = selected.name;
            if (help) help.textContent = 'File siap diunggah.';
        }
    });
});
</script>
@endpush
@endsection
