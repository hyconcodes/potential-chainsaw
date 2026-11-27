@props(['name', 'label', 'type' => 'text'])

@php($hasError = $errors->has($name))

<div>
    <label for="{{ $name }}" class="mb-1.5 block text-[13px] font-semibold text-ink">{{ $label }}</label>

    <input
        id="{{ $name }}"
        name="{{ $name }}"
        type="{{ $type }}"
        @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
        {{ $attributes->class(['field', 'border-danger' => $hasError]) }}
    >

    @error($name)
        <p id="{{ $name }}-error" class="mt-1.5 flex items-start gap-1.5 text-[13px] font-medium text-danger">
            <svg class="mt-0.5 size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="9" />
                <path d="M12 8v5M12 16.5v.5" />
            </svg>
            {{ $message }}
        </p>
    @enderror
</div>
