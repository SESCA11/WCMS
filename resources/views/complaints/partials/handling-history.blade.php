@php
    $timeline = $timeline ?? collect();
    $visibleLimit = 6;
    $visibleTimeline = $timeline->take($visibleLimit);
    $hasMore = $timeline->count() > $visibleLimit;
@endphp
<div class="complaint-handling-history" aria-labelledby="handling-history-title">
    @if($timeline->isEmpty())
        <div class="complaint-handling-history-empty"><strong>Belum ada riwayat penanganan.</strong><span>Perkembangan tiket akan muncul di sini setelah aktivitas pertama dilakukan.</span></div>
    @else
        @php $__i = 0; $__switched = false; @endphp
        <div class="complaint-handling-history-items">
            @foreach($timeline as $event)
                @if(!$__switched && $__i === $visibleLimit && $hasMore)
                    </div>
                    <details class="complaint-handling-history-more">
                        <summary>Lihat Semua ({{ $timeline->count() }})</summary>
                        <div class="complaint-handling-history-items">
                    @php $__switched = true; @endphp
                @endif
                @php
                    $eventRole = in_array($event['role'], ['cs','vm','3pl'], true) ? $event['role'] : 'system';
                    $isSystem = $eventRole === 'system';
                    $timelineIcon = $eventRole === '3pl' ? 'bi-truck' : ($eventRole === 'vm' ? 'bi-shield-check' : ($eventRole === 'cs' ? 'bi-headset' : 'bi-activity'));
                @endphp
                <div class="complaint-handling-history-item complaint-handling-history-item--{{ $eventRole }} {{ $isSystem ? 'complaint-handling-history-item--system' : '' }}">
                    <div class="complaint-handling-history-dot"><i class="bi {{ $timelineIcon }}" aria-hidden="true"></i></div>
                    <div class="complaint-handling-history-content">
                        <div class="complaint-handling-history-meta">
                            <span class="complaint-handling-history-actor">{{ $event['actor'] ?: 'Sistem WCMS' }}</span>
                            @if(! $isSystem)
                                <span class="complaint-handling-history-badge">{{ strtoupper($eventRole) }}</span>
                            @endif
                            @if($event['recipient'])
                                <span class="complaint-handling-history-to">→ {{ $event['recipient'] }}</span>
                            @endif
                            <time class="complaint-handling-history-time" datetime="{{ $event['at']->toIso8601String() }}">{{ $event['at']->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }}</time>
                        </div>
                        <div class="complaint-handling-history-body">
                            <div class="complaint-handling-history-title">{{ $event['title'] }}</div>
                            @if($event['description'])
                                <div class="complaint-handling-history-description">{{ $event['description'] }}</div>
                            @endif
                            @foreach($event['attachments'] ?? [] as $attachment)
                                <a class="complaint-handling-history-attachment" href="{{ $attachment['url'] }}" target="_blank" rel="noopener"><i class="bi bi-paperclip" aria-hidden="true"></i>{{ $attachment['label'] }}</a>
                            @endforeach
                        </div>
                        @if(isset($event['replies']) && $event['replies']->isNotEmpty())
                            <div class="complaint-handling-history-replies">
                                @foreach($event['replies'] as $reply)
                                    @php
                                        $replyRole = in_array($reply['role'] ?? null, ['cs','vm','3pl'], true) ? $reply['role'] : 'system';
                                        $replyIsSystem = $replyRole === 'system';
                                        $replyIcon = $replyRole === '3pl' ? 'bi-truck' : ($replyRole === 'vm' ? 'bi-shield-check' : ($replyRole === 'cs' ? 'bi-headset' : 'bi-activity'));
                                    @endphp
                                    <div class="complaint-handling-history-item complaint-handling-history-item--reply complaint-handling-history-item--{{ $replyRole }} {{ $replyIsSystem ? 'complaint-handling-history-item--system' : '' }}">
                                        <div class="complaint-handling-history-dot--reply"><i class="bi {{ $replyIcon }}" aria-hidden="true"></i></div>
                                        <div class="complaint-handling-history-content">
                                            <div class="complaint-handling-history-meta">
                                                <span class="complaint-handling-history-actor">{{ $reply['actor'] ?: 'Sistem WCMS' }}</span>
                                                @if(! $replyIsSystem)
                                                    <span class="complaint-handling-history-badge">{{ strtoupper($replyRole) }}</span>
                                                @endif
                                                @if($reply['recipient'])
                                                    <span class="complaint-handling-history-to">→ {{ $reply['recipient'] }}</span>
                                                @endif
                                                <time class="complaint-handling-history-time">{{ $reply['at']->copy()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i') }}</time>
                                            </div>
                                            <div class="complaint-handling-history-body">
                                                <div class="complaint-handling-history-title">{{ $reply['title'] }}</div>
                                                @if($reply['description'])
                                                    <div class="complaint-handling-history-description">{{ $reply['description'] }}</div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
                @php $__i++; @endphp
            @endforeach
            @if($hasMore)
                </div>
                </details>
            @else
                </div>
            @endif
    @endif
</div>
