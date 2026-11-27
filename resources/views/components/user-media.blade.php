@props(['media', 'alt' => ''])

<figure {{ $attributes->class('relative overflow-hidden rounded-thumb bg-chip') }}>
    @if ($media->isVideo())
        <video
            src="{{ $media->url() }}"
            class="size-full object-cover"
            controls
            playsinline
            preload="metadata"
        ></video>
    @else
        <img
            src="{{ $media->url() }}"
            alt="{{ $alt }}"
            class="size-full object-cover"
            loading="lazy"
            decoding="async"
        >
    @endif
</figure>
