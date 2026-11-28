<?php

use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Livewire\Concerns\HandlesReports;
use App\Models\Post;
use App\Models\User;
use App\Services\FeedService;
use App\Services\PostService;
use App\Services\SettingsService;
use App\Services\UnlockService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Feed')] class extends Component
{
    use HandlesReports;

    public string $tab = 'for_you';

    public int $batch = 1;

    public ?int $unlockUserId = null;

    #[Computed]
    public function viewer(): User
    {
        return auth()->user()->fresh([
            'profile.avatar',
            'profile.profilePicture',
            'wallet',
            'unlocksMade',
            'blocksMade',
            'blocksReceived',
        ]);
    }

    /**
     * @return array{posts: Collection<int, Post>, has_more: bool}
     */
    #[Computed]
    public function feed(): array
    {
        $service = app(FeedService::class);

        return $this->tab === 'following'
            ? $service->following($this->viewer, $this->batch)
            : $service->forYou($this->viewer, $this->batch);
    }

    /**
     * @return Collection<int, Post>
     */
    #[Computed]
    public function posts(): Collection
    {
        return $this->feed['posts'];
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->feed['has_more'];
    }

    #[Computed]
    public function walletBalance(): int
    {
        return (int) ($this->viewer->wallet?->total() ?? 0);
    }

    #[Computed]
    public function unlockUser(): ?User
    {
        if ($this->unlockUserId === null) {
            return null;
        }

        return User::query()
            ->with(['profile.avatar', 'profile.profilePicture'])
            ->find($this->unlockUserId);
    }

    #[Computed]
    public function unlockPrice(): int
    {
        return max(0, (int) app(SettingsService::class)->get('unlock_price_coins'));
    }

    public function showTab(string $tab): void
    {
        if (! in_array($tab, ['for_you', 'following'], true)) {
            return;
        }

        $this->tab = $tab;
        $this->batch = 1;
        $this->refreshFeed();
    }

    public function loadMore(): void
    {
        if (! $this->hasMore) {
            return;
        }

        $this->batch++;
        $this->refreshFeed();
    }

    public function toggleLike(int $postId): void
    {
        $post = Post::query()->findOrFail($postId);

        app(PostService::class)->toggleLike($this->viewer, $post);

        $this->refreshFeed();
    }

    public function deletePost(int $postId): void
    {
        $post = Post::query()->findOrFail($postId);

        app(PostService::class)->delete($this->viewer, $post);

        $this->refreshFeed();
        $this->dispatch('toast', message: 'Post deleted.');
    }

    public function openUnlock(int $userId): void
    {
        $this->unlockUserId = $userId;
        unset($this->unlockUser);

        $this->dispatch('open-sheet', name: 'unlock');
    }

    public function unlockProfile(): void
    {
        $owner = $this->unlockUser;

        if ($owner === null) {
            return;
        }

        try {
            app(UnlockService::class)->unlock($this->viewer, $owner);
        } catch (SubscriptionRequiredException) {
            $this->dispatch(
                'toast',
                message: 'Buy a coin plan before unlocking profiles.',
                actionLabel: 'See plans',
                actionUrl: route('plans'),
            );

            return;
        } catch (InsufficientCoinsException $exception) {
            $this->dispatch(
                'toast',
                message: "Not enough coins. You need {$exception->required}.",
                actionLabel: 'Top up',
                actionUrl: route('plans'),
            );

            return;
        } catch (MessagingBlockedException|\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        $this->unlockUserId = null;
        unset($this->unlockUser, $this->viewer);

        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Profile unlocked.');
    }

    private function refreshFeed(): void
    {
        unset($this->feed, $this->posts, $this->hasMore);
    }
};
?>

<div>
    <header class="flex items-center justify-between px-4 pt-safe">
        <div class="flex h-14 items-center">
            <x-brand-mark :size="36" :with-name="true" />
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('plans') }}" wire:navigate aria-label="Your coins">
                <x-coin-pill :amount="$this->walletBalance" />
            </a>

            <x-notification-bell />

            <a
                href="{{ route('profiles.show', $this->viewer->username) }}"
                class="icon-btn"
                aria-label="Your profile"
                wire:navigate
            >
                <x-user-avatar :user="$this->viewer" :size="34" />
            </a>
        </div>
    </header>

    <section class="px-4 pt-1">
        <div class="grid grid-cols-2 gap-1 rounded-pill bg-chip p-1" role="tablist" aria-label="Feed">
            @foreach (['for_you' => 'For you', 'following' => 'Following'] as $key => $label)
                <button
                    type="button"
                    wire:click="showTab('{{ $key }}')"
                    role="tab"
                    aria-selected="{{ $tab === $key ? 'true' : 'false' }}"
                    @class([
                        'h-10 rounded-pill text-[13px] font-semibold transition',
                        'bg-white text-ink shadow-soft' => $tab === $key,
                        'text-muted' => $tab !== $key,
                    ])
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </section>

    <main class="mt-3 space-y-3 px-4">
        @if ($this->posts->isEmpty())
            <div class="card px-6 py-14 text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M6 4h12a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2Z" />
                        <path d="M8 9h8M8 13h8M8 17h5" />
                    </svg>
                </div>

                @if ($this->tab === 'following')
                    <h2 class="mt-4 text-[18px] font-semibold text-ink">Nothing here yet</h2>
                    <p class="mt-2 text-[14px] leading-relaxed text-muted">Follow people to see their posts here.</p>

                    <button type="button" class="btn btn-secondary mt-5" wire:click="showTab('for_you')">
                        See the For you feed
                    </button>
                @else
                    <h2 class="mt-4 text-[18px] font-semibold text-ink">No posts yet</h2>
                    <p class="mt-2 text-[14px] leading-relaxed text-muted">Be the first to share something with your campus.</p>

                    <a href="{{ route('posts.compose') }}" class="btn mt-5" wire:navigate>Write a post</a>
                @endif
            </div>
        @else
            @foreach ($this->posts as $post)
                <x-post-card :post="$post" wire:key="post-{{ $post->getKey() }}" />
            @endforeach

            @if ($this->hasMore)
                <div wire:intersect="loadMore" class="h-px" aria-hidden="true"></div>

                <div wire:loading wire:target="loadMore" class="space-y-3" aria-hidden="true">
                    @for ($i = 0; $i < 2; $i++)
                        <div class="rounded-card bg-white p-4 shadow-soft">
                            <div class="flex items-center gap-2.5">
                                <div class="size-10 animate-pulse rounded-full bg-chip"></div>
                                <div class="space-y-1.5">
                                    <div class="h-3 w-24 animate-pulse rounded-pill bg-chip"></div>
                                    <div class="h-2.5 w-12 animate-pulse rounded-pill bg-chip"></div>
                                </div>
                            </div>
                            <div class="mt-3 space-y-2">
                                <div class="h-3 w-full animate-pulse rounded-pill bg-chip"></div>
                                <div class="h-3 w-2/3 animate-pulse rounded-pill bg-chip"></div>
                            </div>
                        </div>
                    @endfor
                </div>
            @else
                <p class="py-6 text-center text-[13px] text-muted">You&rsquo;re all caught up.</p>
            @endif
        @endif
    </main>

    <div class="pointer-events-none fixed inset-x-0 bottom-[104px] z-30 mx-auto w-full max-w-[480px] px-4">
        <a
            href="{{ route('posts.compose') }}"
            wire:navigate
            class="pointer-events-auto ml-auto grid size-14 place-items-center rounded-full bg-accent text-accent-ink shadow-lift transition active:scale-95"
            aria-label="Write a post"
        >
            <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M12 5v14M5 12h14" />
            </svg>
        </a>
    </div>

    @if ($this->unlockUser)
        <x-unlock-sheet
            :user="$this->unlockUser"
            :price="$this->unlockPrice"
            :balance="$this->walletBalance"
            :has-subscribed="$this->viewer->hasSubscribed()"
        />
    @endif

    <x-report-sheet />
</div>
