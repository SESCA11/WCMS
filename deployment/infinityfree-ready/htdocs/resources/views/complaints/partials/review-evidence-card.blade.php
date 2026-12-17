@php
    $sourcePath = $evidence->path ?: parse_url($evidence->url ?: '', PHP_URL_PATH);
    $extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));
    $isImage = in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    $isVideo = in_array($extension, ['mp4', 'webm', 'mov'], true);
    $isPdf = $extension === 'pdf';
    $fileExists = $evidence->path && \Illuminate\Support\Facades\Storage::disk('public')->exists($evidence->path);
    $fileSize = $fileExists ? \Illuminate\Support\Facades\Storage::disk('public')->size($evidence->path) : null;
    $fileName = $evidence->title ?: basename($sourcePath ?: 'Lampiran');
@endphp
<article class="review-evidence-card review-evidence-card--horizontal">
    <div class="review-evidence-thumb">
        @if($isImage && ($fileExists || $evidence->url))
            <img src="{{ route('evidence.preview', $evidence) }}" alt="Pratinjau {{ $fileName }}" loading="lazy" onerror="this.remove();this.parentElement.innerHTML='<i class=&quot;bi bi-image&quot; aria-hidden=&quot;true&quot;></i>'">
        @elseif($isVideo)
            <i class="bi bi-camera-video" aria-hidden="true"></i>
        @else
            <i class="{{ $isPdf ? 'bi bi-file-earmark-pdf-fill' : 'bi bi-file-earmark-text' }}" aria-hidden="true"></i>
        @endif
    </div>
    <div class="review-evidence-copy">
        <strong title="{{ $fileName }}">{{ $fileName }}</strong>
        <small class="review-evidence-size">{{ $fileSize !== null ? number_format($fileSize / 1048576, 1).' MB' : ($evidence->url ? 'Link eksternal' : 'Ukuran tidak tersedia') }}</small>
        <div class="review-evidence-links">
            <a href="{{ route('evidence.preview', $evidence) }}" target="_blank" rel="noopener noreferrer"><i class="bi bi-eye" aria-hidden="true"></i> Lihat</a>
            <a href="{{ route('evidence.download', $evidence) }}"><i class="bi bi-download" aria-hidden="true"></i> Unduh</a>
        </div>
    </div>
</article>
