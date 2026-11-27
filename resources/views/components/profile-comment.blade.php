@props(['comment'])

@php
    $post = $comment->post;
    $postAuthor = $post?->is_anonymous
        ? $post->anon_name
        : ($post?->user?->username ?? null);
@endphp

<article class="rounded-card bg-white p-4 shadow-soft">
    <div class="flex items-center gap-2">
        <span class="chip h-6 px-2 text-[11px]">{{ $comment->isReply() ? 'Reply' : 'Comment' }}</span>

        @if ($comment->is_anonymous)
            <span class="chip h-6 px-2 text-[11px]">Anonymous</span>
            <span class="truncate text-[13px] font-semibold text-ink">{{ $comment->anon_name }}</span>
        @endif

        <x-time-ago :at="$comment->created_at" class="ml-auto text-[12px] text-muted" />
    </div>

    <p class="mt-2 whitespace-pre-line break-words text-[14px] leading-relaxed text-ink">{{ $comment->body }}</p>

    @if ($post)
        <a
            href="{{ route('posts.show', $post) }}"
            wire:navigate
            class="mt-2 inline-flex items-center gap-1 text-[13px] font-semibold text-brand-soft-ink"
        >
            @if ($comment->isReply())
                Reply on a post
            @else
                Comment on a post
            @endif

            @if ($postAuthor)
                by {{ $post->is_anonymous ? $postAuthor : '@'.$postAuthor }}
            @endif
        </a>
    @endif
</article>
