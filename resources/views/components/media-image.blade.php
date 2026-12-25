@props(['src', 'alt' => 'Cover Image', 'variant' => 'grid'])
@php
    $preview = \App\Support\InfoPreview::forImage($src);
    // Lazy images use their actual layout width. The second size supports older browsers.
    [$sizes, $classes] = match ($variant) {
        'detail' => ['(max-width: 405px) calc(100vw - 80px), 325px', 'thumb-img w-full h-full'],
        'chapter' => ['auto, (max-width: 639px) calc(50vw - 24px), (max-width: 1023px) calc((100vw - 64px) / 3), (max-width: 1310px) calc(25vw - 20px), 308px', 'chapter-thumb-img'],
        'category' => ['auto, 242px', 'thumb-img w-full h-full'],
        'collection' => ['auto, 302px', 'thumb-img w-full h-full'],
        'carousel' => ['auto, 256px', 'w-full h-full object-cover'],
        'wishlist' => ['auto, 302px', 'w-full h-full object-cover'],
        'list' => ['auto, 256px', 'w-[256px] h-[360px] object-cover'],
        'notification' => ['74px', 'h-full w-full object-cover'],
        'grid' => ['auto, 302px', 'thumb-img w-full h-full object-cover'],
    };
@endphp
<img src="{{ $preview?->originalUrl(false) ?? $src }}" alt="{{ $alt }}"
     @if($preview)
         srcset="{{ $preview->srcset(small: $variant === 'notification') }}"
         sizes="{{ $sizes }}"
         onerror="this.onerror = null; this.removeAttribute('srcset')"
     @endif
     class="{{ $classes }}"
     @if($variant !== 'detail') loading="lazy" decoding="async" @endif
>
