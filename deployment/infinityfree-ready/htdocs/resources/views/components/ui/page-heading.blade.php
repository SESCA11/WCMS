@props(['title', 'eyebrow' => null, 'description' => null, 'titleId' => null])
<div {{ $attributes->class(['wcms-page-heading']) }}>
    <div class="wcms-page-heading-copy">
        @if($eyebrow)<span class="wcms-eyebrow">{{ $eyebrow }}</span>@endif
        <h1 @if($titleId) id="{{ $titleId }}" @endif>{{ $title }}</h1>
        @if($description)<p>{{ $description }}</p>@endif
        {{ $meta ?? '' }}
    </div>
    @if(trim((string) $slot) !== '')<div class="wcms-page-heading-actions">{{ $slot }}</div>@endif
</div>
