<?php

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\ProfileLockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\Block;
use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Services\ChatService;
use App\Services\FeedService;
use App\Services\FollowService;
use App\Services\PostService;
use App\Services\UnlockService;
use App\Support\Media\ProfileView;
use App\Support\MediaVisibility;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public int $profileUserId = 0;

    public string $tab = 'about';

    public string $postSubTab = 'posts';

    public int $socialBatch = 1;

    public ?int $unlockUserId = null;

    public string $reportReason = '';

    public string $reportDetails = '';

    public function mount(string $username): void
    {
        $user = User::query()->where('username', $username)->firstOrFail();
        $viewer = auth()->user();

        if (! $viewer->is($user) && $viewer->isBlockedWith($user)) {
            abort(404);
        }

        if ($viewer->is($user) && ! $user->isOnboarded()) {
            $this->redirect($user->isAdmin() ? route('admin.dashboard') : route('onboarding'), navigate: true);

            return;
        }

        abort_unless($user->profile?->isOnboarded(), 404);

        $this->profileUserId = $user->getKey();
    }

    /**
     * The owner is loaded fresh and never kept in public Livewire state, so
     * private account fields such as email cannot leak into the payload.
     */
    #[Computed]
    public function profileUser(): User
    {
        return User::query()
            ->with(['profile.school', 'profile.avatar'])
            ->findOrFail($this->profileUserId);
    }

    #[Computed]
    public function profileView(): ProfileView
    {
        return app(MediaVisibility::class)->forViewer(auth()->user(), $this->profileUser);
    }

    #[Computed]
    public function profile(): \App\Models\Profile
    {
        return $this->profileUser->profile;
    }

    #[Computed]
    public function isSelf(): bool
    {
        return auth()->id() === $this->profileUserId;
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Media>
     */
    #[Computed]
    public function photos(): \Illuminate\Support\Collection
    {
        return $this->profileView->media->where('type', \App\Enums\MediaType::Photo)->values();
    }

    /**
     * @return \Illuminate\Support\Collection<int, \App\Models\Media>
     */
    #[Computed]
    public function videos(): \Illuminate\Support\Collection
    {
        return $this->profileView->media->where('type', \App\Enums\MediaType::Video)->values();
    }

    #[Computed]
    public function unlockPrice(): int
    {
        return (int) app(\App\Services\SettingsService::class)->get('unlock_price_coins');
    }

    /**
     * @return array{posts: int, followers: int, following: int}
     */
    #[Computed]
    public function stats(): array
    {
        return app(FeedService::class)->profileStats($this->profileUser, auth()->user());
    }

    #[Computed]
    public function isFollowing(): bool
    {
        if ($this->isSelf) {
            return false;
        }

        return auth()->user()->isFollowing($this->profileUser);
    }

    /**
     * @return array{items: \Illuminate\Support\Collection<int, \App\Models\Post|\App\Models\Comment>, has_more: bool}
     */
    #[Computed]
    public function social(): array
    {
        $feed = app(FeedService::class);

        if ($this->postSubTab === 'posts') {
            $page = $feed->profilePosts($this->profileUser, auth()->user(), $this->socialBatch);

            return ['items' => $page['posts'], 'has_more' => $page['has_more']];
        }

        $page = $feed->authoredComments(
            $this->profileUser,
            $this->postSubTab === 'replies' ? 'replies' : 'comments',
            $this->socialBatch,
        );

        return ['items' => $page['items'], 'has_more' => $page['has_more']];
    }

    #[Computed]
    public function hasMoreSocial(): bool
    {
        return $this->social['has_more'];
    }

    #[Computed]
    public function walletBalance(): int
    {
        return (int) (auth()->user()->wallet?->total() ?? 0);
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

    public function showTab(string $tab): void
    {
        if (in_array($tab, ['about', 'photos', 'posts'], true)) {
            $this->tab = $tab;
        }
    }

    public function showPostSubTab(string $tab): void
    {
        if (! in_array($tab, ['posts', 'comments', 'replies'], true)) {
            return;
        }

        $this->postSubTab = $tab;
        $this->socialBatch = 1;

        unset($this->social, $this->hasMoreSocial);
    }

    public function loadMoreSocial(): void
    {
        if (! $this->hasMoreSocial) {
            return;
        }

        $this->socialBatch++;

        unset($this->social, $this->hasMoreSocial);
    }

    public function toggleFollow(): void
    {
        abort_if($this->isSelf, 403);

        try {
            app(FollowService::class)->toggle(auth()->user(), $this->profileUser);
        } catch (\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        unset($this->isFollowing, $this->stats, $this->social, $this->hasMoreSocial);
    }

    public function toggleLike(int $postId): void
    {
        $post = Post::query()->findOrFail($postId);

        app(PostService::class)->toggleLike(auth()->user(), $post);

        unset($this->social, $this->hasMoreSocial);
    }

    public function deletePost(int $postId): void
    {
        $post = Post::query()->findOrFail($postId);

        app(PostService::class)->delete(auth()->user(), $post);

        unset($this->social, $this->hasMoreSocial, $this->stats);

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
            app(UnlockService::class)->unlock(auth()->user(), $owner);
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

        unset(
            $this->unlockUser,
            $this->profileView,
            $this->profileUser,
            $this->profile,
            $this->social,
            $this->hasMoreSocial,
        );

        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Profile unlocked.');
    }

    public function submitReport(): void
    {
        abort_if($this->isSelf, 403);

        $this->validate([
            'reportReason' => ['required', Rule::enum(ReportReason::class)],
            'reportDetails' => ['nullable', 'string', 'max:500'],
        ], [
            'reportReason.required' => 'Choose a reason.',
        ]);

        $report = new Report([
            'reporter_id' => auth()->id(),
            'reason' => $this->reportReason,
            'details' => $this->reportDetails !== '' ? $this->reportDetails : null,
            'status' => ReportStatus::Open,
        ]);

        $report->reportable()->associate($this->profileUser);
        $report->save();

        unset($this->profileUser);

        $this->reset('reportReason', 'reportDetails');
        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Report sent. Thanks for keeping the campus safe.');
    }

    public function block(): void
    {
        abort_if($this->isSelf, 403);

        Block::query()->firstOrCreate([
            'blocker_id' => auth()->id(),
            'blocked_id' => $this->profileUserId,
        ]);

        $this->redirect(route('home'), navigate: true);
    }

    public function requestUnlock(): void
    {
        $owner = $this->profileUser;

        try {
            app(UnlockService::class)->unlock(auth()->user(), $owner);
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

        unset($this->profileView, $this->profileUser, $this->profile);

        $this->dispatch('toast', message: 'Profile unlocked. Say hi, it is free.');
    }

    public function sayHi(): void
    {
        abort_if($this->isSelf, 403);

        try {
            $conversation = app(ChatService::class)->sayHi(auth()->user(), $this->profileUser);
        } catch (ProfileLockedException) {
            $this->dispatch('toast', message: 'Unlock this profile before saying hi.');

            return;
        } catch (MessagingBlockedException|\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        $this->redirect(route('chats.show', $conversation), navigate: true);
    }

    #[Computed]
    public function existingConversation(): ?Conversation
    {
        return app(ChatService::class)->between(auth()->user(), $this->profileUser);
    }
};
?>

@php
    $view = $this->profileView;
    $profile = $this->profile;
    $owner = $this->profileUser;
    $locked = $view->locked;
@endphp

<div>
    <header class="flex h-14 items-center gap-2 px-4 pt-safe">
        <a href="{{ url()->previous() !== url()->current() ? url()->previous() : route('home') }}" class="icon-btn" aria-label="Go back" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 5-7 7 7 7" />
            </svg>
        </a>

        <h1 class="min-w-0 flex-1 truncate text-[17px] font-bold tracking-tight text-ink">&#64;{{ $owner->username }}</h1>

        @unless ($this->isSelf)
            <button type="button" class="icon-btn" aria-label="More actions" x-data x-on:click="$dispatch('open-sheet', { name: 'actions' })">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <circle cx="5" cy="12" r="1" fill="currentColor" stroke="none" />
                    <circle cx="12" cy="12" r="1" fill="currentColor" stroke="none" />
                    <circle cx="19" cy="12" r="1" fill="currentColor" stroke="none" />
                </svg>
            </button>
        @endunless
    </header>

    @if ($locked)
        <main class="px-6 pt-8">
            <div class="flex flex-col items-center text-center">
                <x-user-avatar :user="$owner" :size="120" shape="stadium" />

                <div class="mt-5 flex items-center gap-2">
                    <h2 class="text-[24px] font-bold tracking-tight text-ink">&#64;{{ $owner->username }}</h2>

                    <span class="chip" aria-label="Private profile">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <rect x="5" y="10" width="14" height="10" rx="2.5" />
                            <path d="M8.5 10V7.5a3.5 3.5 0 0 1 7 0V10" />
                        </svg>
                        Private
                    </span>
                </div>

                <p class="mt-1 text-[14px] text-muted">
                    {{ $profile->age() }} &middot; {{ $profile->locationLabel() ?? 'Campus' }}
                </p>
            </div>

            <div class="card mt-8 p-6">
                <h3 class="text-[19px] font-bold tracking-tight text-ink">Unlock this profile</h3>
                <p class="mt-2 text-[14px] leading-relaxed text-muted">
                    See &#64;{{ $owner->username }}&rsquo;s photos, videos and full profile. One payment, permanent for you.
                </p>

                <div class="mt-5 flex items-center justify-between gap-3">
                    <x-coin-pill :amount="$this->unlockPrice" />

                    @php($balance = (int) (auth()->user()->wallet?->total() ?? 0))
                    <span class="text-[13px] font-medium text-muted">Your balance: {{ number_format($balance) }}</span>
                </div>

                <div class="mt-5 space-y-3">
                    @if (! auth()->user()->hasSubscribed())
                        <a href="{{ route('plans') }}" class="btn" wire:navigate>Get coins to continue</a>
                    @elseif ($balance < $this->unlockPrice)
                        <a href="{{ route('plans') }}" class="btn" wire:navigate>Top up coins</a>
                    @else
                        <x-ui.button type="button" wire:click="requestUnlock">Unlock for {{ number_format($this->unlockPrice) }} coins</x-ui.button>
                    @endif

                    <a href="{{ route('home') }}" class="btn btn-secondary" wire:navigate>Not now</a>
                </div>
            </div>
        </main>
    @else
        <main class="px-4 pt-6">
            <div class="flex flex-col items-center text-center">
                <x-user-avatar :user="$owner" :size="120" shape="stadium" />

                <div class="mt-5 flex items-center gap-2">
                    <h2 class="text-[24px] font-bold tracking-tight text-ink">&#64;{{ $owner->username }}</h2>

                    @if ($this->isSelf)
                        <span class="chip">{{ $profile->visibility?->label() }}</span>
                    @endif
                </div>

                <p class="mt-1 text-[14px] text-muted">
                    {{ $profile->age() }}@if ($profile->locationLabel()) &middot; {{ $profile->locationLabel() }}@endif
                    @if ($profile->school) &middot; {{ $profile->school->name }} @endif
                </p>

                <div class="mt-4 flex gap-2">
                    <span class="chip">{{ $profile->department ?: 'Student' }}</span>
                    @if ($profile->level)
                        <span class="chip">{{ $profile->level }} level</span>
                    @endif
                </div>

                <div class="mt-4 flex items-center justify-center gap-8">
                    <div class="text-center">
                        <p class="text-[17px] font-bold text-ink">{{ \App\Support\Formats::count($this->stats['posts']) }}</p>
                        <p class="text-[12px] text-muted">Posts</p>
                    </div>

                    <div class="text-center">
                        <p class="text-[17px] font-bold text-ink">{{ \App\Support\Formats::count($this->stats['followers']) }}</p>
                        <p class="text-[12px] text-muted">Followers</p>
                    </div>

                    <div class="text-center">
                        <p class="text-[17px] font-bold text-ink">{{ \App\Support\Formats::count($this->stats['following']) }}</p>
                        <p class="text-[12px] text-muted">Following</p>
                    </div>
                </div>

                @unless ($this->isSelf)
                    <div class="mt-4 flex w-full max-w-[320px] items-center gap-2">
                        <button
                            type="button"
                            wire:click="toggleFollow"
                            wire:loading.attr="disabled"
                            wire:target="toggleFollow"
                            @class([
                                'h-11 flex-1 rounded-pill text-[14px] font-semibold transition active:scale-95 disabled:opacity-50',
                                'bg-accent text-accent-ink' => ! $this->isFollowing,
                                'bg-chip text-ink' => $this->isFollowing,
                            ])
                            aria-pressed="{{ $this->isFollowing ? 'true' : 'false' }}"
                        >
                            {{ $this->isFollowing ? 'Following' : 'Follow' }}
                        </button>

                        <x-ui.button type="button" wire:click="sayHi" wire:loading.attr="disabled" wire:target="sayHi" class="!h-11 flex-1">
                            @if ($this->existingConversation)
                                Chat
                            @else
                                <span aria-hidden="true">&#128075;</span> Say hi
                            @endif
                        </x-ui.button>
                    </div>
                @endunless
            </div>

            <div class="mt-6 grid grid-cols-3 gap-2 rounded-pill bg-chip p-1" role="tablist" aria-label="Profile sections">
                @foreach (['about' => 'About', 'photos' => 'Photos', 'posts' => 'Posts'] as $key => $label)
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

            @if ($tab === 'about')
                <section class="mt-4 space-y-2">
                    @if ($profile->bio)
                        <div class="card p-5">
                            <h3 class="text-[13px] font-semibold uppercase tracking-widest text-muted">Bio</h3>
                            <p class="mt-2 whitespace-pre-line text-[15px] leading-relaxed text-ink">{{ $profile->bio }}</p>
                        </div>
                    @endif

                    @php($details = $profile->details ?? [])

                    @if (count($details) > 0)
                        <div class="card p-5">
                            <h3 class="text-[13px] font-semibold uppercase tracking-widest text-muted">Personal details</h3>

                            <dl class="mt-3 space-y-3 text-[14px]">
                                @foreach ([
                                    'Relationship goal' => $details['relationship_goal'] ?? null,
                                    'Height' => isset($details['height_cm']) ? $details['height_cm'].' cm' : null,
                                    'Religion' => $details['religion'] ?? null,
                                    'Smoking' => $details['smoking'] ?? null,
                                    'Drinking' => $details['drinking'] ?? null,
                                    'Languages' => isset($details['languages']) ? implode(', ', $details['languages']) : null,
                                ] as $label => $value)
                                    @if (filled($value))
                                        <div class="flex items-start justify-between gap-4">
                                            <dt class="text-muted">{{ $label }}</dt>
                                            <dd class="text-right font-medium text-ink">{{ $value }}</dd>
                                        </div>
                                    @endif
                                @endforeach
                            </dl>
                        </div>

                        @foreach ([
                            'Interests' => $details['interests'] ?? [],
                            'Personality' => $details['traits'] ?? [],
                        ] as $label => $values)
                            @if (count($values) > 0)
                                <div class="card p-5">
                                    <h3 class="text-[13px] font-semibold uppercase tracking-widest text-muted">{{ $label }}</h3>
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        @foreach ($values as $value)
                                            <span class="chip">{{ $value }}</span>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        @endforeach
                    @endif

                    @if (! $profile->bio && count($details) === 0)
                        <div class="card px-6 py-12 text-center">
                            <h3 class="text-[18px] font-semibold text-ink">Nothing here yet</h3>
                            <p class="mt-2 text-[14px] leading-relaxed text-muted">&#64;{{ $owner->username }} hasn&rsquo;t added a bio or details.</p>
                        </div>
                    @endif
                </section>
            @elseif ($tab === 'photos')
                <section class="mt-4">
                    @if ($this->photos->isEmpty() && $this->videos->isEmpty())
                        <div class="card px-6 py-12 text-center">
                            <h3 class="text-[18px] font-semibold text-ink">No photos yet</h3>
                            <p class="mt-2 text-[14px] leading-relaxed text-muted">When photos are added they show up here.</p>
                        </div>
                    @else
                        <div class="grid grid-cols-2 gap-2">
                            @foreach ($this->photos as $photo)
                                <x-user-media :media="$photo" class="aspect-[4/5]" />
                            @endforeach

                            @foreach ($this->videos as $video)
                                <x-user-media :media="$video" class="aspect-[4/5]" />
                            @endforeach
                        </div>
                    @endif
                </section>
            @else
                <section class="mt-4">
                    @if ($this->isSelf)
                        <div class="grid grid-cols-3 gap-1 rounded-pill bg-chip p-1" role="tablist" aria-label="Your social activity">
                            @foreach (['posts' => 'Posts', 'comments' => 'Comments', 'replies' => 'Replies'] as $key => $label)
                                <button
                                    type="button"
                                    wire:click="showPostSubTab('{{ $key }}')"
                                    role="tab"
                                    aria-selected="{{ $postSubTab === $key ? 'true' : 'false' }}"
                                    @class([
                                        'h-9 rounded-pill text-[12px] font-semibold transition',
                                        'bg-white text-ink shadow-soft' => $postSubTab === $key,
                                        'text-muted' => $postSubTab !== $key,
                                    ])
                                >
                                    {{ $label }}
                                </button>
                            @endforeach
                        </div>
                    @endif

                    @php($items = $this->social['items'])

                    @if ($items->isEmpty())
                        <div class="card mt-4 px-6 py-12 text-center">
                            @if ($postSubTab === 'posts')
                                <h3 class="text-[18px] font-semibold text-ink">No posts yet</h3>

                                @if ($this->isSelf)
                                    <p class="mt-2 text-[14px] leading-relaxed text-muted">Share something with your campus.</p>
                                    <a href="{{ route('posts.compose') }}" class="btn mt-5" wire:navigate>Write a post</a>
                                @else
                                    <p class="mt-2 text-[14px] leading-relaxed text-muted">When &#64;{{ $owner->username }} posts, it shows up here.</p>
                                @endif
                            @else
                                <h3 class="text-[18px] font-semibold text-ink">
                                    No {{ $postSubTab === 'replies' ? 'replies' : 'comments' }} yet
                                </h3>
                                <p class="mt-2 text-[14px] leading-relaxed text-muted">
                                    {{ $postSubTab === 'replies' ? 'Replies you write show up here.' : 'Comments you write show up here.' }}
                                </p>
                            @endif
                        </div>
                    @else
                        <div class="mt-4 space-y-3">
                            @foreach ($items as $item)
                                @if ($item instanceof \App\Models\Post)
                                    <x-post-card :post="$item" wire:key="profile-post-{{ $item->getKey() }}" />
                                @else
                                    <x-profile-comment :comment="$item" wire:key="profile-comment-{{ $item->getKey() }}" />
                                @endif
                            @endforeach

                            @if ($this->hasMoreSocial)
                                <div wire:intersect="loadMoreSocial" class="h-px" aria-hidden="true"></div>

                                <div wire:loading wire:target="loadMoreSocial" class="rounded-card bg-white p-4 shadow-soft" aria-hidden="true">
                                    <div class="space-y-2">
                                        <div class="h-3 w-1/3 animate-pulse rounded-pill bg-chip"></div>
                                        <div class="h-3 w-full animate-pulse rounded-pill bg-chip"></div>
                                        <div class="h-3 w-2/3 animate-pulse rounded-pill bg-chip"></div>
                                    </div>
                                </div>
                            @else
                                <p class="py-4 text-center text-[13px] text-muted">You&rsquo;re all caught up.</p>
                            @endif
                        </div>
                    @endif
                </section>
            @endif

            @if ($this->isSelf)
                <a href="{{ route('me') }}" class="btn btn-secondary mt-6" wire:navigate>Account settings</a>
            @endif
        </main>
    @endif

    @if ($this->unlockUser)
        <x-unlock-sheet
            :user="$this->unlockUser"
            :price="$this->unlockPrice"
            :balance="$this->walletBalance"
            :has-subscribed="auth()->user()->hasSubscribed()"
        />
    @endif

    @unless ($this->isSelf)
        <x-sheet name="actions" title="More actions">
            <div class="mt-4 space-y-2">
                <button type="button" class="flex h-12 w-full items-center gap-3 rounded-pill px-4 text-left text-[15px] font-medium text-ink transition hover:bg-surface" x-on:click="$dispatch('close-sheet'); $dispatch('open-sheet', { name: 'report' })">
                    <svg class="size-5 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 9v4M12 17v.5" />
                        <path d="M10.3 4.2 3.4 16.4A2 2 0 0 0 5.2 19.4h13.6a2 2 0 0 0 1.8-3L13.7 4.2a2 2 0 0 0-3.4 0Z" />
                    </svg>
                    Report profile
                </button>

                <button
                    type="button"
                    class="flex h-12 w-full items-center gap-3 rounded-pill px-4 text-left text-[15px] font-medium text-danger transition hover:bg-surface"
                    wire:click="block"
                    wire:confirm="Block {{ '@'.$owner->username }}? You will both disappear from each other's grid, feed and chats."
                >
                    <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="8.5" />
                        <path d="m6 6 12 12" />
                    </svg>
                    Block &#64;{{ $owner->username }}
                </button>
            </div>
        </x-sheet>

        <x-sheet name="report" title="Report profile">
            <p class="mt-2 text-[14px] leading-relaxed text-muted">Tell us what is wrong. Reports are private and reviewed by the team.</p>

            <form wire:submit="submitReport" class="mt-4 space-y-3">
                <div class="space-y-2" role="radiogroup" aria-label="Reason">
                    @foreach (\App\Enums\ReportReason::options() as $reason)
                        <label class="flex cursor-pointer items-center gap-3 rounded-card bg-surface px-4 py-3 text-[14px]">
                            <input type="radio" wire:model="reportReason" value="{{ $reason['value'] }}" class="size-4 border-line text-accent focus:ring-accent">
                            <span class="font-medium text-ink">{{ $reason['label'] }}</span>
                        </label>
                    @endforeach
                </div>

                @error('reportReason') <p class="text-[13px] font-medium text-danger">{{ $message }}</p> @enderror

                <textarea wire:model="reportDetails" rows="3" maxlength="500" class="field field-area" placeholder="Anything else we should know? (optional)"></textarea>
                @error('reportDetails') <p class="text-[13px] font-medium text-danger">{{ $message }}</p> @enderror

                <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submitReport">
                    <span wire:loading.remove wire:target="submitReport">Send report</span>
                    <span wire:loading wire:target="submitReport">Sending&hellip;</span>
                </x-ui.button>
            </form>
        </x-sheet>
    @endunless
</div>
