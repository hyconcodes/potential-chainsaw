@props(['name', 'label', 'type' => 'text'])

@php($hasError = $errors->has($name))

<div>
    <label for="{{ $name }}" class="mb-1.5 block text-[13px] font-semibold text-ink">{{ $label }}</label>

    @if ($type === 'password')
        <div x-data="{ show: false }" class="relative">
            <input
                id="{{ $name }}"
                name="{{ $name }}"
                type="password"
                x-bind:type="show ? 'text' : 'password'"
                @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
                {{ $attributes->class(['field pr-14', 'border-danger' => $hasError]) }}
            >

            <button
                type="button"
                x-on:click="show = ! show"
                x-bind:aria-label="show ? 'Hide password' : 'Show password'"
                aria-controls="{{ $name }}"
                class="absolute right-1 top-1/2 grid size-11 -translate-y-1/2 place-items-center rounded-full text-muted transition hover:bg-surface hover:text-ink"
            >
                <svg x-show="! show" class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6Z" />
                    <circle cx="12" cy="12" r="2.5" />
                </svg>

                <svg x-show="show" x-cloak class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 12s3.5-6 9-6 9 6 9 6-3.5 6-9 6-9-6-9-6Z" />
                    <circle cx="12" cy="12" r="2.5" />
                    <path d="m4 4 16 16" />
                </svg>
            </button>
        </div>
    @else
        <input
            id="{{ $name }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if ($hasError) aria-invalid="true" aria-describedby="{{ $name }}-error" @endif
            {{ $attributes->class(['field', 'border-danger' => $hasError]) }}
        >
    @endif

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
