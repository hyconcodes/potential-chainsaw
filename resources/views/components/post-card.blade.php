@props(['post'])

@php
    $viewer = auth()->user();
    $canViewMedia = $viewer !== null && app(\App\Support\MediaVisibility::class)->canView($viewer, $post->user);
    $quoted = $post->quotedPost;
    $quotedBlocked = $quoted !== null
        && $viewer !== null
        && $quoted->user !== null
        && $viewer->isBlockedWith($quoted->user);
    $liked = (bool) ($post->liked_by_viewer ?? false);
    $canDelete = $viewer !== null && ($post->isOwnedBy($viewer) || $viewer->isAdmin());
    $canReport = $viewer !== null && ! $viewer->isAdmin() && ! $post->isOwnedBy($viewer) && ! $post->trashed();
    $mediaCount = $post->media->count();
@endphp

<article {{ $attributes->class('rounded-card bg-white p-4 shadow-soft') }}>
    <div class="flex items-start gap-1">
        <div class="min-w-0 flex-1">
            <x-author :item="$post" :size="40" />
        </div>

        @if ($canDelete || $canReport)
            <div class="relative shrink-0" x-data="{ open: false }">
                <button
                    type="button"
                    class="icon-btn size-9 bg-transparent text-muted"
                    aria-label="Post actions"
                    x-on:click="open = !open"
                >
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <circle cx="5" cy="12" r="1" fill="currentColor" stroke="none" />
                        <circle cx="12" cy="12" r="1" fill="currentColor" stroke="none" />
                        <circle cx="19" cy="12" r="1" fill="currentColor" stroke="none" />
                    </svg>
                </button>

                <div
                    x-show="open"
                    x-cloak
                    x-on:click.outside="open = false"
                    class="absolute right-0 top-10 z-20 w-40 rounded-tile bg-white p-1 shadow-lift"
                >
                    @if ($canDelete)
                        <button
                            type="button"
                            class="flex h-11 w-full items-center rounded-thumb px-3 text-left text-[14px] font-medium text-danger"
                            wire:click="deletePost({{ $post->getKey() }})"
                            wire:confirm="Delete this post? This cannot be undone."
                            x-on:click="open = false"
                        >
                            Delete
                        </button>
                    @endif

                    @if ($canReport)
                        <button
                            type="button"
                            class="flex h-11 w-full items-center rounded-thumb px-3 text-left text-[14px] font-medium text-ink"
                            wire:click="openReport('post', {{ $post->getKey() }})"
                            x-on:click="open = false"
                        >
                            Report post
                        </button>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @if ($post->body)
        <div
            class="mt-3"
            x-data="{ expanded: false, needs: false }"
            x-init="needs = $refs.body.scrollHeight > $refs.body.clientHeight + 2"
        >
            <p
                x-ref="body"
                :class="expanded ? '' : 'line-clamp-6'"
                class="whitespace-pre-line break-words text-[15px] leading-relaxed text-ink"
            >{{ $post->body }}</p>

            <button
                type="button"
                x-show="needs && !expanded"
                x-on:click="expanded = true"
                class="mt-1 text-[13px] font-semibold text-muted"
            >
                See more
            </button>
        </div>
    @endif

    @if ($mediaCount > 0)
        @if ($canViewMedia)
            <div @class(['mt-3 grid gap-1.5', 'grid-cols-2' => $mediaCount > 1])>
                @foreach ($post->media as $media)
                    @php
                        $mediaClass = match (true) {
                            $mediaCount === 1 => 'aspect-[4/5]',
                            $mediaCount === 3 && $loop->first => 'aspect-square col-span-2',
                            default => 'aspect-square',
                        };
                    @endphp

                    <x-post-media :media="$media" :can-view="true" :class="$mediaClass" />
                @endforeach
            </div>
        @else
            <div class="mt-3 flex items-center gap-2 rounded-thumb bg-chip px-3 py-3 text-[13px] text-muted">
                <svg class="size-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="5" y="10" width="14" height="10" rx="2.5" />
                    <path d="M8.5 10V7.5a3.5 3.5 0 0 1 7 0V10" />
                </svg>
                Unlock this profile to see their media.
            </div>
        @endif
    @endif

    @if ($post->isQuote())
        <div class="mt-3">
            @if ($quoted === null || $quoted->trashed())
                <div class="rounded-tile bg-surface p-3 text-[13px] italic text-muted">This post was deleted</div>
            @elseif ($quotedBlocked)
                <div class="rounded-tile bg-surface p-3 text-[13px] italic text-muted">This post is unavailable</div>
            @else
                <a
                    href="{{ route('posts.show', $quoted) }}"
                    wire:navigate
                    class="block rounded-tile bg-surface p-3 transition active:scale-[.99]"
                >
                    <x-author :item="$quoted" :size="28" :with-time="false" :link="false" />

                    @if ($quoted->body)
                        <p class="mt-2 line-clamp-3 text-[13px] leading-relaxed text-muted">{{ $quoted->body }}</p>
                    @endif

                    @if ($quoted->media->isNotEmpty())
                        <p class="mt-2 text-[12px] font-medium text-muted">{{ $quoted->media->count() }} media</p>
                    @endif
                </a>
            @endif
        </div>
    @endif

    <div class="mt-2 flex items-center gap-1">
        <button
            type="button"
            wire:click="toggleLike({{ $post->getKey() }})"
            @class([
                'flex h-11 min-w-11 items-center gap-1.5 rounded-pill px-2 text-[13px] font-medium transition active:scale-95',
                'text-danger' => $liked,
                'text-muted' => ! $liked,
            ])
            aria-pressed="{{ $liked ? 'true' : 'false' }}"
            aria-label="{{ $liked ? 'Unlike' : 'Like' }}"
        >
            @if ($liked)
                <svg class="size-5" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true">
                    <path d="M12 20s-7-4.5-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.5 12 20 12 20Z" />
                </svg>
            @else
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 20s-7-4.5-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.5 12 20 12 20Z" />
                </svg>
            @endif

            <span>{{ \App\Support\Formats::count((int) ($post->likes_count ?? 0)) }}</span>
        </button>

        <a
            href="{{ route('posts.show', $post) }}"
            wire:navigate
            class="flex h-11 items-center gap-1.5 rounded-pill px-2 text-[13px] font-medium text-muted transition active:scale-95"
            aria-label="Comments"
        >
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M20 11.5a7.5 7.5 0 0 1-11 6.6L4 20l1.4-4.4A7.5 7.5 0 1 1 20 11.5Z" />
            </svg>
            <span>{{ \App\Support\Formats::count((int) ($post->comments_count ?? 0)) }}</span>
        </a>

        <a
            href="{{ route('posts.compose', ['quote' => $post->getKey()]) }}"
            wire:navigate
            class="flex h-11 items-center gap-1.5 rounded-pill px-2 text-[13px] font-medium text-muted transition active:scale-95"
            aria-label="Quote this post"
        >
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M7 7h9a4 4 0 0 1 4 4v1M17 17H8a4 4 0 0 1-4-4v-1" />
                <path d="m14 4 3 3-3 3M10 20l-3-3 3-3" />
            </svg>
            <span>{{ \App\Support\Formats::count((int) ($post->reposts_count ?? 0)) }}</span>
        </a>
    </div>
</article>
