@php
    $timeline = $timeline ?? collect();
    $visibleTimeline = !empty($compact) ? $timeline->take(3) : $timeline->take(10);
@endphp
<div class="wcms-activity-timeline{{ !empty($compact) ? ' wcms-activity-timeline--compact' : '' }}">
    @if($visibleTimeline->isNotEmpty())
        <ol>
            @foreach($visibleTimeline as $event)
                <li>
                    <span class="wcms-activity-dot" aria-hidden="true"></span>
                    <div class="wcms-activity-content">
                        <div class="wcms-activity-heading"><strong>{{ $event['title'] }}</strong><span>{{ $event['role'] ? strtoupper($event['role']) : 'Role tidak tersedia' }}@if($event['actor']) · {{ $event['actor'] }}@endif</span></div>
                        @if($event['description'])<p>{{ $event['description'] }}</p>@endif
                        <time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }}</time>
                    </div>
                </li>
            @endforeach
        </ol>
        @if($timeline->count() > $visibleTimeline->count())
            <details class="wcms-activity-more"><summary>{{ !empty($compact) ? 'Lihat Riwayat Aktivitas' : 'Lihat aktivitas sebelumnya' }} ({{ $timeline->count() }})</summary>
                <ol>
                    @foreach($timeline->slice(3) as $event)
                        <li><span class="wcms-activity-dot" aria-hidden="true"></span><div class="wcms-activity-content"><div class="wcms-activity-heading"><strong>{{ $event['title'] }}</strong><span>{{ $event['role'] ? strtoupper($event['role']) : 'Role tidak tersedia' }}@if($event['actor']) · {{ $event['actor'] }}@endif</span></div>@if($event['description'])<p>{{ $event['description'] }}</p>@endif<time datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }}</time></div></li>
                    @endforeach
                </ol>
            </details>
        @endif
    @else
        <p class="wcms-activity-empty">Belum ada aktivitas yang tercatat.</p>
    @endif
</div>
