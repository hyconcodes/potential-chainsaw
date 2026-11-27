@props(['item', 'size' => 40, 'withTime' => true, 'link' => true])

@php($author = app(\App\Support\AuthorPresenter::class)->for($item, auth()->user()))

<div {{ $attributes->class('flex min-w-0 items-center gap-2.5') }}>
    @if ($author->anonymous)
        <x-anon-avatar :size="$size" />

        <div class="min-w-0">
            <div class="flex min-w-0 items-center gap-2">
                <span class="truncate text-[15px] font-semibold text-ink">{{ $author->name }}</span>

                @if ($author->showAnonymousChip)
                    <span class="chip h-6 shrink-0 px-2 text-[11px]">Anonymous</span>
                @endif
            </div>

            @if ($withTime)
                <x-time-ago :at="$item->created_at" class="block text-[12px] text-muted" />
            @endif
        </div>
    @elseif ($link && $author->locked && $author->userId !== null)
        <button type="button" wire:click="openUnlock({{ $author->userId }})" class="flex min-w-0 items-center gap-2.5 text-left">
            <x-user-avatar :user="$item->user" :size="$size" />

            <div class="min-w-0">
                <span class="truncate text-[15px] font-semibold text-ink">&#64;{{ $author->name }}</span>
                <span class="block text-[12px] text-muted">Unlock to view profile</span>
            </div>
        </button>
    @elseif ($link && $author->username !== null)
        <a href="{{ route('profiles.show', $author->username) }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
            <x-user-avatar :user="$item->user" :size="$size" />

            <div class="min-w-0">
                <span class="truncate text-[15px] font-semibold text-ink">&#64;{{ $author->name }}</span>

                @if ($withTime)
                    <x-time-ago :at="$item->created_at" class="block text-[12px] text-muted" />
                @endif
            </div>
        </a>
    @else
        <x-user-avatar :user="$item->user" :size="$size" />

        <div class="min-w-0">
            <span class="truncate text-[15px] font-semibold text-ink">&#64;{{ $author->name }}</span>

            @if ($withTime)
                <x-time-ago :at="$item->created_at" class="block text-[12px] text-muted" />
            @endif
        </div>
    @endif
</div>
