@props(['comment', 'expanded' => false, 'replyingToId' => null, 'replyAnonymous' => false])

@php
    $viewer = auth()->user();
    $liked = (bool) ($comment->liked_by_viewer ?? false);
    $canDelete = $viewer !== null && ($comment->isOwnedBy($viewer) || $viewer->isAdmin());
    $canReport = $viewer !== null && ! $viewer->isAdmin() && ! $comment->isOwnedBy($viewer);
    $replies = $comment->replies;
    $visibleReplies = $expanded ? $replies : $replies->take(2);
    $hiddenCount = max(0, $replies->count() - $visibleReplies->count());
    $isReplying = $replyingToId === $comment->getKey();
@endphp

<div id="comment-{{ $comment->getKey() }}" class="rounded-card bg-white p-4 shadow-soft">
    <div class="flex items-start gap-2">
        <div class="min-w-0 flex-1">
            <x-author :item="$comment" :size="32" :with-time="false" />
        </div>

        <x-time-ago :at="$comment->created_at" class="shrink-0 text-[12px] text-muted" />
    </div>

    <div class="mt-2 rounded-thumb bg-surface px-3 py-2">
        <p class="whitespace-pre-line break-words text-[14px] leading-relaxed text-ink">{{ $comment->body }}</p>
    </div>

    <div class="mt-1 flex items-center gap-1">
        <button
            type="button"
            wire:click="toggleCommentLike({{ $comment->getKey() }})"
            @class([
                'flex h-10 items-center gap-1 rounded-pill px-2 text-[13px] font-semibold',
                'text-danger' => $liked,
                'text-muted' => ! $liked,
            ])
            aria-pressed="{{ $liked ? 'true' : 'false' }}"
        >
            {{ $liked ? 'Liked' : 'Like' }}
            @if ((int) ($comment->likes_count ?? 0) > 0)
                <span>{{ \App\Support\Formats::count((int) $comment->likes_count) }}</span>
            @endif
        </button>

        <button
            type="button"
            wire:click="startReply({{ $comment->getKey() }})"
            class="flex h-10 items-center rounded-pill px-2 text-[13px] font-semibold text-muted"
        >
            Reply
        </button>

        @if ($canDelete)
            <button
                type="button"
                wire:click="deleteComment({{ $comment->getKey() }})"
                wire:confirm="Delete this comment? Its replies will be removed too."
                class="flex h-10 items-center rounded-pill px-2 text-[13px] font-semibold text-danger"
            >
                Delete
            </button>
        @endif

        @if ($canReport)
            <button
                type="button"
                wire:click="openReport('comment', {{ $comment->getKey() }})"
                class="flex h-10 items-center rounded-pill px-2 text-[13px] font-semibold text-muted"
            >
                Report
            </button>
        @endif
    </div>

    @if ($isReplying)
        <x-reply-form :target-id="$comment->getKey()" :anonymous="$replyAnonymous" />
    @endif

    @if ($replies->isNotEmpty())
        <div class="mt-3 space-y-3 border-l-2 border-line pl-4">
            @foreach ($visibleReplies as $reply)
                <x-comment-reply
                    :comment="$reply"
                    :replying-to-id="$replyingToId"
                    :reply-anonymous="$replyAnonymous"
                />
            @endforeach

            @if ($hiddenCount > 0)
                <button
                    type="button"
                    wire:click="expandComments({{ $comment->getKey() }})"
                    class="text-[13px] font-semibold text-brand-soft-ink"
                >
                    View {{ $hiddenCount }} {{ $hiddenCount === 1 ? 'reply' : 'replies' }}
                </button>
            @endif
        </div>
    @endif
</div>
