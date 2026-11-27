@props(['at'])

@php
    $label = \App\Support\TimeAgo::short($at);
@endphp

<time
    datetime="{{ $at->toIso8601String() }}"
    x-data="{
        at: {{ $at->getTimestamp() * 1000 }},
        label: @js($label),
        tick() {
            const seconds = Math.max(0, Math.floor((Date.now() - this.at) / 1000));

            if (seconds < 60) {
                this.label = 'now';
            } else if (seconds < 3600) {
                this.label = Math.floor(seconds / 60) + 'm';
            } else if (seconds < 86400) {
                this.label = Math.floor(seconds / 3600) + 'h';
            } else if (seconds < 604800) {
                this.label = Math.floor(seconds / 86400) + 'd';
            } else {
                const date = new Date(this.at);
                const sameYear = date.getFullYear() === new Date().getFullYear();

                this.label = date.toLocaleDateString('en-US', sameYear
                    ? { month: 'short', day: 'numeric' }
                    : { month: 'short', day: 'numeric', year: 'numeric' });
            }
        },
        init() {
            this.tick();
            setInterval(() => this.tick(), 60000);
        }
    }"
    x-text="label"
    {{ $attributes }}
>{{ $label }}</time>
