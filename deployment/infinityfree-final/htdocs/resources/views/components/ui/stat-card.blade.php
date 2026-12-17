@props(['label', 'value', 'href', 'icon' => 'ticket-perforated', 'tone' => 'info', 'hint' => ''])
<a {{ $attributes->class(['wcms-stat-card']) }} href="{{ $href }}" data-tone="{{ $tone }}">
    <span class="wcms-stat-icon"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
    <span class="wcms-stat-label">{{ $label }}</span>
    <strong class="wcms-stat-value">{{ number_format($value) }}</strong>
    <span class="wcms-stat-hint"><span>{{ $hint }}</span><i class="bi bi-arrow-up-right" aria-hidden="true"></i></span>
</a>
