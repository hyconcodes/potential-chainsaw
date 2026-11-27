@props(['variant' => 'primary', 'type' => 'button'])

<button
    type="{{ $type }}"
    {{ $attributes->class([
        'btn' => $variant === 'primary',
        'btn btn-secondary' => $variant === 'secondary',
        'inline-flex h-8 items-center rounded-pill px-3.5 text-[13px] font-medium text-muted' => $variant === 'ghost',
        'btn bg-danger' => $variant === 'danger',
    ]) }}
>
    {{ $slot }}
</button>
