@props(['message', 'own' => false, 'lastInGroup' => true])

<div @class(['flex', 'justify-end' => $own, 'justify-start' => ! $own])>
    <div class="flex max-w-[78%] flex-col gap-1 {{ $own ? 'items-end' : 'items-start' }}">
        <div @class([
            'rounded-card px-4 py-2.5 text-[15px] leading-relaxed',
            'rounded-br-md bg-accent text-accent-ink' => $own,
            'rounded-bl-md bg-chip text-ink' => ! $own,
        ])>
            {{ $message->body }}
        </div>

        @if ($lastInGroup)
            <p class="px-1 text-[11px] text-muted">
                {{ $message->created_at?->format('H:i') }}
                @if ($own)
                    &middot; {{ $message->isRead() ? 'Seen' : 'Sent' }}
                @endif
            </p>
        @endif
    </div>
</div>
