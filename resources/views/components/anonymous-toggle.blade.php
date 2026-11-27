@props(['on' => false, 'property' => 'anonymous'])

<button
    type="button"
    role="switch"
    aria-checked="{{ $on ? 'true' : 'false' }}"
    wire:click="$toggle('{{ $property }}')"
    @class([
        'chip shrink-0 gap-2',
        'chip-on' => $on,
    ])
>
    <span @class([
        'grid size-5 place-items-center rounded-full text-[10px] font-bold',
        'bg-white/15 text-white' => $on,
        'bg-ink text-white' => ! $on,
    ])>U</span>

    <span>Anonymous</span>
</button>
