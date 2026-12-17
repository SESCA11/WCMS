@if(isset($complaintReports) && $complaintReports->isNotEmpty())
<section class="complaint-report-inbox" aria-labelledby="complaint-report-inbox-title">
    <div class="complaint-report-inbox-heading"><div><span class="eyebrow">INPUT KELUHAN 3PL</span><h2 id="complaint-report-inbox-title">Laporan Kendala Masuk</h2><p>Laporan vendor yang diarahkan ke ruang kerja ini.</p></div><span class="complaint-report-count">{{ $complaintReports->count() }} laporan</span></div>
    <div class="complaint-report-grid">
        @foreach($complaintReports as $report)
            <article class="complaint-report-card">
                <div class="complaint-report-card-top"><span class="complaint-report-number"><i class="bi bi-ticket-perforated me-1" aria-hidden="true"></i>{{ $report->report_no }} <button type="button" class="complaint-report-copy" data-copy-ticket="{{ $report->report_no }}" title="Salin nomor tiket" aria-label="Salin nomor tiket {{ $report->report_no }}"><i class="bi bi-copy" aria-hidden="true"></i></button></span><span class="complaint-report-status">{{ $report->status }}</span></div>
                <div class="complaint-report-card-body"><h3>{{ $report->displayIssueType() }}</h3><p>{{ mb_strimwidth($report->details, 0, 180, '...') }}</p><dl><div><dt>Resi Wahana</dt><dd>{{ $report->waybill_no }}</dd></div><div><dt>Resi Vendor</dt><dd>{{ $report->vendor_waybill }}</dd></div><div><dt>Vendor</dt><dd>{{ $report->vendor?->name ?: 'Vendor 3PL' }}</dd></div><div><dt>Dikirim</dt><dd>{{ $report->submitted_at?->format('d M Y, H:i') }}</dd></div></dl></div>
                @if($report->evidence_path)<div class="complaint-report-attachment"><i class="bi bi-paperclip"></i>{{ $report->evidence_original_name ?: 'Bukti pendukung tersedia' }}</div>@endif
            </article>
        @endforeach
    </div>
</section>
<script>
document.querySelectorAll('[data-copy-ticket]').forEach((button) => button.addEventListener('click', async () => {
    try { await navigator.clipboard.writeText(button.dataset.copyTicket); button.innerHTML = '<i class="bi bi-check2" aria-hidden="true"></i>'; setTimeout(() => { button.innerHTML = '<i class="bi bi-copy" aria-hidden="true"></i>'; }, 1400); } catch (_) {}
}));
</script>
@endif
