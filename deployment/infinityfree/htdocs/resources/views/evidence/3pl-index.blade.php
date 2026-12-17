@extends('layout')

@section('content')
@php
    $fileKind = static function ($evidence): array {
        $source = $evidence->path ?: parse_url($evidence->url ?: '', PHP_URL_PATH);
        $extension = strtolower(pathinfo((string) $source, PATHINFO_EXTENSION));
        return [$extension, in_array($extension, ['jpg','jpeg','png','gif','webp'], true), in_array($extension, ['mp4','webm','mov'], true)];
    };
@endphp
<section class="pl-evidence-page">
    <header class="pl-evidence-heading">
        <div><x-ui.page-heading eyebrow="PUSAT BUKTI" title="Bukti &amp; Lampiran" description="Tinjau seluruh foto, video, dan dokumen pada complaint yang ditugaskan ke vendor Anda." /></div>
        <div class="pl-evidence-count"><span><i class="bi bi-paperclip" aria-hidden="true"></i></span><strong>{{ number_format($total) }}</strong><small>lampiran tiket vendor</small></div>
    </header>

    <section class="pl-evidence-panel">
        <form method="get" action="{{ route('3pl.evidence.index') }}" class="pl-evidence-search"><label><i class="bi bi-search" aria-hidden="true"></i><span class="visually-hidden">Cari lampiran atau tiket</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Cari judul bukti, nomor tiket, atau nomor resi..."></label><button type="submit"><i class="bi bi-funnel" aria-hidden="true"></i> Cari</button>@if(filled($filters['search'] ?? null))<a href="{{ route('3pl.evidence.index') }}">Reset</a>@endif</form>
        <div class="pl-evidence-grid">
            @forelse($evidences as $evidence)
                @php
                    [$extension,$isImage,$isVideo] = $fileKind($evidence);
                @endphp
            <article class="pl-evidence-card">
                    <a class="pl-evidence-preview" href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener" aria-label="Tinjau {{ $evidence->title ?: 'lampiran' }} untuk tiket {{ $evidence->complaint?->ticket_no }}">
                        @if($isImage)
                            <img src="{{ route('evidence.preview',$evidence) }}" alt="Pratinjau {{ $evidence->title ?: 'bukti complaint' }}" loading="lazy">
                        @elseif($isVideo)
                            <span class="pl-evidence-file-tile pl-evidence-file-tile--video"><i class="bi bi-play-circle-fill" aria-hidden="true"></i><small>VIDEO</small></span>
                        @else
                            <span class="pl-evidence-file-tile {{ $evidence->url ? 'pl-evidence-file-tile--link' : ($extension==='pdf' ? 'pl-evidence-file-tile--pdf' : '') }}"><i class="bi {{ $evidence->url ? 'bi-link-45deg' : ($extension==='pdf' ? 'bi-file-earmark-pdf-fill' : 'bi-file-earmark-text-fill') }}" aria-hidden="true"></i><small>{{ strtoupper($evidence->url ? 'LINK' : ($extension ?: 'FILE')) }}</small></span>
                        @endif
                        <span class="pl-evidence-open"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i> {{ $evidence->url ? 'Buka tautan' : 'Lihat bukti' }}</span>
                    </a>
                    <div class="pl-evidence-card-info">
                        <div class="pl-evidence-ticket-row"><a href="{{ route('complaints.show',$evidence->complaint) }}"><i class="bi bi-ticket-detailed" aria-hidden="true"></i>{{ $evidence->complaint?->ticket_no ?: 'Tiket' }}</a><span class="{{ $evidence->url ? 'is-link' : ($isVideo ? 'is-video' : ($extension==='pdf' ? 'is-pdf' : '')) }}">{{ $evidence->url ? 'TAUTAN' : strtoupper($extension ?: 'FILE') }}</span></div>
                        <strong class="pl-evidence-title" title="{{ $evidence->title }}">{{ $evidence->title ?: basename($evidence->path ?: $evidence->url) }}</strong>
                        <p>{{ $evidence->description ?: 'Lampiran pendukung complaint.' }}</p>
                        @if($evidence->url)<a class="pl-evidence-link-host" href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener"><i class="bi bi-link-45deg" aria-hidden="true"></i><span>{{ parse_url($evidence->url, PHP_URL_HOST) ?: 'Buka tautan lampiran' }}</span><i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>@endif
                        <div class="pl-evidence-meta"><span><i class="bi bi-person-circle" aria-hidden="true"></i>{{ $evidence->user?->name ?: 'Pengguna WCMS' }}</span><time datetime="{{ $evidence->created_at?->toIso8601String() }}"><i class="bi bi-clock" aria-hidden="true"></i>{{ $evidence->created_at?->diffForHumans() }}</time></div>
                    </div>
                    <a class="pl-evidence-review" href="{{ route('evidence.preview',$evidence) }}" target="_blank" rel="noopener"><i class="bi {{ $evidence->url ? 'bi-box-arrow-up-right' : 'bi-eye' }}" aria-hidden="true"></i> {{ $evidence->url ? 'Buka tautan' : 'Lihat lampiran' }}</a>
                </article>
            @empty
                <div class="pl-evidence-empty"><span><i class="bi bi-file-earmark-image" aria-hidden="true"></i></span><strong>{{ filled($filters['search'] ?? null) ? 'Lampiran tidak ditemukan' : 'Belum ada bukti lampiran' }}</strong><small>{{ filled($filters['search'] ?? null) ? 'Coba kata kunci atau nomor tiket yang berbeda.' : 'Lampiran akan muncul setelah ditambahkan ke complaint yang ditugaskan.' }}</small></div>
            @endforelse
        </div>
        @if($evidences->hasPages())<footer class="pl-evidence-footer"><span>Menampilkan {{ $evidences->firstItem() }}–{{ $evidences->lastItem() }} dari {{ number_format($evidences->total()) }} bukti</span>{{ $evidences->links() }}</footer>@endif
    </section>
</section>
@endsection
