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

    <section class="card border-0 shadow-sm followups-table-card" aria-label="Daftar permintaan follow-up customer">
        <div class="table-responsive"><table class="table table-hover align-middle mb-0 followups-table {{ auth()->user()->role === 'cs' ? 'followups-table--cs' : 'followups-table--3pl' }}">
            @if(auth()->user()->role === 'cs')
            <colgroup><col class="col-number"><col class="col-ticket"><col class="col-waybill"><col class="col-vendor"><col class="col-request"><col class="col-date"><col class="col-status"><col class="col-action"></colgroup><thead><tr><th>No.</th><th>No. Tiket</th><th>No. Resi Wahana</th><th>Nama 3PL</th><th>Permintaan Follow-up</th><th>Tanggal Permintaan</th><th>Status</th><th>Aksi</th></tr></thead>
            <tbody>
                @forelse($followUps as $index=>$followUp)@php($complaint=$followUp->complaint)@php($result=$followUp->children->where('status','Completed')->sortByDesc('contacted_at')->first())
                <tr><td>{{ $followUps->firstItem()+$index }}</td><td><strong>{{ $complaint->ticket_no }}</strong></td><td>{{ $complaint->waybill_no ?: '—' }}</td><td>{{ $complaint->vendor?->name ?: '—' }}</td><td class="followups-request-cell"><strong>{{ $followUp->issue_type }}</strong><span>{{ \Illuminate\Support\Str::limit($followUp->issue_details ?: $followUp->result, 100) }}</span></td><td>{{ $followUp->created_at?->format('d M Y, H:i') ?: '—' }}</td><td><span class="badge {{ $result ? 'text-bg-success' : 'text-bg-warning' }}">{{ $result ? 'Sudah Dikonfirmasi CS' : 'Menunggu Konfirmasi CS' }}</span></td><td><button class="btn btn-sm {{ $result ? 'btn-outline-primary' : 'btn-primary' }}" type="button" data-bs-toggle="modal" data-bs-target="#customerFollowupModal" data-followup-id="{{ $followUp->id }}" data-ticket-no="{{ $complaint->ticket_no }}" data-waybill="{{ $complaint->waybill_no ?: '—' }}" data-vendor="{{ $complaint->vendor?->name ?: '—' }}" data-request-type="{{ $followUp->issue_type }}" data-request-details="{{ $followUp->issue_details ?: $followUp->result }}" data-request-date="{{ $followUp->created_at?->format('d M Y, H:i') }}" data-result-status="{{ $result?->follow_up_status }}" data-result="{{ $result?->result }}" data-additional-note="{{ $result?->additional_note }}" data-result-date="{{ $result?->sent_to_vendor_at?->format('d M Y, H:i') }}" data-cs-name="{{ $result?->creator?->name }}"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Detail</button></td></tr>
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
    <div class="modal fade" id="customerFollowupModal" tabindex="-1" aria-labelledby="customerFollowupModalTitle" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content border-0 shadow"><form id="customerFollowupForm" method="post" enctype="multipart/form-data" action="{{ old('followup_id') ? url('/customer-follow-ups/'.old('followup_id')) : '' }}" novalidate>@csrf @method('PUT')<input type="hidden" name="followup_id" value="{{ old('followup_id') }}"><input type="hidden" name="submission_token" value="{{ old('submission_token', (string) \Illuminate\Support\Str::uuid()) }}">
        <input type="hidden" name="additional_note" value="">
        <div class="modal-header"><div><span class="followups-kicker">FOLLOW UP CUSTOMER</span><h2 class="modal-title h5 mb-0" id="customerFollowupModalTitle">Detail Permintaan</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button></div>
        <div class="modal-body"><div class="followups-modal-ticket mb-3"><strong id="followupModalTicket">Pilih tiket</strong><span id="followupModalWaybill"></span><span id="followupModalVendor"></span><small id="followupModalRequestDate"></small><b id="followupModalRequestType"></b><p class="mb-0" id="followupModalRequestDetails"></p></div>
            <div id="followupFormFields">
            {{-- Status Follow Up is intentionally no longer collected; the server records completion. --}}
            <div class="mb-3"><label class="form-label" for="followupModalResult">Hasil Komunikasi <span class="text-danger">*</span></label><textarea class="form-control" name="result" id="followupModalResult" rows="4" maxlength="5000" placeholder="Catat hasil atau upaya komunikasi dengan customer…">{{ old('result') }}</textarea><div class="form-text" id="followupResultHelp">Wajib diisi kecuali customer belum dapat memberi informasi.</div><div class="invalid-feedback">Isi hasil komunikasi customer.</div></div>
            <div class="row g-3"><div class="col-md-6"><label class="form-label" for="followupEvidenceFile">Upload gambar <span class="text-secondary">(opsional)</span></label><input class="form-control" type="file" name="evidence_file" id="followupEvidenceFile" accept="image/jpeg,image/png,image/webp"><div class="form-text">Pilih upload gambar atau link.</div></div><div class="col-md-6"><label class="form-label" for="followupEvidenceUrl">Link bukti <span class="text-secondary">(opsional)</span></label><input class="form-control" type="url" name="evidence_url" id="followupEvidenceUrl" placeholder="https://…"></div></div></div>
            <div id="followupReadOnlyResult" class="border rounded p-3 d-none"><div class="d-flex flex-wrap justify-content-between gap-2"><strong id="followupReadOnlyCs"></strong><span class="badge text-bg-success" id="followupReadOnlyStatus"></span></div><small class="text-secondary" id="followupReadOnlyDate"></small><p id="followupReadOnlyText" class="mt-3 mb-0" style="white-space:pre-line"></p><div id="followupReadOnlyNoteWrap" class="border-top mt-3 pt-3 d-none"><strong class="d-block mb-1">Bukti Tambahan</strong><p id="followupReadOnlyNote" class="mb-0" style="white-space:pre-line"></p></div></div>
        </div><div class="modal-footer"><button class="btn btn-light" type="button" data-bs-dismiss="modal">Tutup</button><button class="btn btn-primary" type="submit" id="followupCompleteButton"><i class="bi bi-send me-1" aria-hidden="true"></i>Kirim Hasil Konfirmasi</button></div>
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
  const evidenceRow=document.createElement('div'); evidenceRow.className='row g-3 mb-3'; evidenceRow.innerHTML='<div class="col-md-6"><label class="form-label">Upload gambar <span class="text-secondary">(opsional)</span></label><input class="form-control" type="file" name="evidence_file" accept="image/jpeg,image/png,image/webp"></div><div class="col-md-6"><label class="form-label">Link bukti <span class="text-secondary">(opsional)</span></label><input class="form-control" type="url" name="evidence_url" placeholder="https://…"></div>'; fields.insertBefore(evidenceRow, readOnly);
  const sync=()=>{result.required=true;};
  csModal.addEventListener('show.bs.modal',event=>{const b=event.relatedTarget;if(!b)return;form.action='/customer-follow-ups/'+encodeURIComponent(b.dataset.followupId);form.querySelector('[name="followup_id"]').value=b.dataset.followupId;form.querySelector('[name="submission_token"]').value=window.crypto?.randomUUID?.()||'{{ (string) \Illuminate\Support\Str::uuid() }}';document.getElementById('followupModalTicket').textContent=b.dataset.ticketNo||'';document.getElementById('followupModalWaybill').textContent='Resi Wahana: '+(b.dataset.waybill||'—');document.getElementById('followupModalVendor').textContent='3PL: '+(b.dataset.vendor||'—');document.getElementById('followupModalRequestDate').textContent='Permintaan diterima: '+(b.dataset.requestDate||'—');document.getElementById('followupModalRequestType').textContent=b.dataset.requestType||'';document.getElementById('followupModalRequestDetails').textContent=b.dataset.requestDetails||'';form.querySelector('[name="result"]').value='';form.querySelector('[name="additional_note"]').value='';form.classList.remove('was-validated');const completed=Boolean(b.dataset.resultStatus);fields.classList.toggle('d-none',completed);readOnly.classList.toggle('d-none',!completed);button.classList.toggle('d-none',completed);if(completed){document.getElementById('followupReadOnlyCs').textContent=b.dataset.csName||'CS';document.getElementById('followupReadOnlyStatus').className='badge '+(b.dataset.resultStatus==='Berhasil Dikonfirmasi'?'text-bg-success':'text-bg-warning');document.getElementById('followupReadOnlyStatus').textContent=b.dataset.resultStatus;document.getElementById('followupReadOnlyDate').textContent='Dikirim '+(b.dataset.resultDate||'?');document.getElementById('followupReadOnlyText').textContent=b.dataset.result||'';const noteWrap=document.getElementById('followupReadOnlyNoteWrap');noteWrap.classList.toggle('d-none',!b.dataset.additionalNote);document.getElementById('followupReadOnlyNote').textContent=b.dataset.additionalNote||'';}sync();});
  form.addEventListener('submit',event=>{sync();if(!form.checkValidity()){event.preventDefault();event.stopPropagation();form.classList.add('was-validated');form.querySelector(':invalid')?.focus();return;}button.disabled=true;button.innerHTML='<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Mengirim?';});
  @if($errors->any() && old('submission_token'))if(window.bootstrap)new bootstrap.Modal(csModal).show();@endif
 }
 const detailModal=document.getElementById('threeplFollowupDetailModal');detailModal?.addEventListener('show.bs.modal',event=>{const d=event.relatedTarget?.dataset;if(!d)return;const fields={detailTicket:d.ticketNo,detailWaybill:'Resi Wahana: '+(d.waybill||'—'),detailVendor:'3PL: '+(d.vendor||'—'),detailRequestDate:'Permintaan diterima: '+(d.requestDate||'—'),detailRequestType:d.requestType,detailRequest:d.requestDetails,detailCsName:d.csName||'CS',detailStatus:d.resultStatus,detailResultDate:'Dikirim '+(d.resultDate||'—'),detailResult:d.result};for(const [id,value] of Object.entries(fields))document.getElementById(id).textContent=value||'';document.getElementById('detailStatus').className='badge '+(d.resultStatus==='Berhasil Dikonfirmasi'?'text-bg-success':'text-bg-warning');const wrap=document.getElementById('detailNoteWrap');wrap.classList.toggle('d-none',!d.additionalNote);document.getElementById('detailNote').textContent=d.additionalNote||'';});
})();
</script>
@endpush
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const fields = document.getElementById('followupFormFields');
    if (!fields || document.getElementById('followupContactFields')) return;
    const group = document.createElement('div');
    group.id = 'followupContactFields';
    group.className = 'row g-3 mb-3';
    group.innerHTML = '<div class="col-md-6"><label class="form-label" for="followupModalAddress">Alamat Alternatif <span class="text-secondary">(opsional)</span></label><textarea class="form-control" name="customer_address" id="followupModalAddress" rows="2" maxlength="5000" placeholder="Alamat atau patokan tambahan"></textarea></div><div class="col-md-6"><label class="form-label" for="followupModalPhone">Nomor Telepon Alternatif <span class="text-secondary">(opsional)</span></label><input class="form-control" name="customer_phone" id="followupModalPhone" maxlength="100" placeholder="Nomor telepon customer"></div>';
    fields.insertBefore(group, document.getElementById('followupReadOnlyResult'));
    document.getElementById('customerFollowupModal')?.addEventListener('show.bs.modal', (event) => {
        group.querySelector('[name="customer_address"]').value = '';
        group.querySelector('[name="customer_phone"]').value = '';
        const button = event.relatedTarget;
        if (button?.dataset.resultStatus && button.dataset.resultStatus !== 'Berhasil Dikonfirmasi') {
            document.getElementById('followupFormFields').classList.remove('d-none');
            document.getElementById('followupReadOnlyResult')?.classList.add('d-none');
            document.getElementById('followupCompleteButton')?.classList.remove('d-none');
        }
    });
});
</script>
@endpush
@endsection
