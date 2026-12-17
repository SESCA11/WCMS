@extends('layout')

@section('content')
<section class="wcms-3pl-history wcms-3pl-history-detail">
    <header class="wcms-3pl-history-heading">
        <div><x-ui.page-heading eyebrow="RIWAYAT CLOSED" title="Detail Complaint" description="Informasi tiket hanya dapat dilihat setelah VM melakukan Final Close." /></div>
        <div class="wcms-3pl-history-detail-actions"><a class="wcms-3pl-history-back" href="{{ route('reports.index',request()->query()) }}"><i class="bi bi-arrow-left" aria-hidden="true"></i>Kembali</a><a class="wcms-3pl-history-export" href="{{ route('reports.complaint.download',$complaint) }}"><i class="bi bi-download" aria-hidden="true"></i><span>Download Laporan</span></a></div>
    </header>
    <article class="wcms-3pl-history-detail-card">
        <div class="wcms-3pl-history-detail-title"><div><small>No. Tiket</small><h2>{{ $complaint->ticket_no }}</h2></div><span class="wcms-3pl-history-status wcms-status--closed"><i aria-hidden="true"></i>Ditutup</span></div>
        <dl class="wcms-3pl-history-data">
            @foreach($reportRows as $label=>$value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
        </dl>
        @include('complaints.partials.activity-timeline', ['timeline' => $activityTimeline])
        @if($complaint->evidences->isNotEmpty())
            <details class="wcms-3pl-history-timeline"><summary>Bukti dan lampiran</summary><div>@foreach($complaint->evidences as $evidence)<article><i aria-hidden="true"></i><span><strong>{{ $evidence->title ?: 'Lampiran complaint' }}</strong><small>{{ $evidence->user?->name ?: 'Pengguna' }} · {{ $evidence->created_at?->format('d M Y H:i') }} · <a href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener">Lihat bukti</a></small></span></article>@endforeach</div></details>
        @endif
    </article>
</section>
@endsection
