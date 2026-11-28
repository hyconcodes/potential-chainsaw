<?php

use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Livewire\Concerns\HandlesReports;
use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\PostService;
use App\Services\SettingsService;
use App\Services\UnlockService;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Post')] class extends Component
{
    use HandlesReports;

    public int $postId = 0;

    public string $commentBody = '';

    public bool $commentAnonymous = false;

    public ?int $replyingToId = null;

    public string $replyBody = '';

    public bool $replyAnonymous = false;

    /** @var array<int, int> */
    public array $expandedComments = [];

    public ?int $unlockUserId = null;

    public function mount(Post $post): void
    {
        $viewer = auth()->user();

        abort_if($viewer->isBlockedWith($post->user), 404);

        $this->postId = $post->getKey();
    }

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

    #[Computed]
    public function post(): Post
    {
        return Post::query()
            ->with([
                'user.profile.avatar',
                'user.profile.profilePicture',
                'media',
                'quotedPost' => fn ($query) => $query->withTrashed()->with([
                    'user.profile.avatar',
                    'user.profile.profilePicture',
                    'media',
                ]),
            ])
            ->withCount(['likes', 'comments', 'reposts'])
            ->withExists([
                'likes as liked_by_viewer' => fn ($query) => $query->where('user_id', $this->viewer->getKey()),
            ])
            ->findOrFail($this->postId);
    }

    /**
     * @return Collection<int, Comment>
     */
    #[Computed]
    public function comments(): Collection
    {
        $viewerId = $this->viewer->getKey();

        return Comment::query()
            ->where('post_id', $this->postId)
            ->whereNull('parent_id')
            ->whereHas('user', fn ($query) => $query
                ->whereNull('suspended_at')
                ->whereNull('banned_at'))
            ->with([
                'user.profile.avatar',
                'user.profile.profilePicture',
                'replyTo.user',
                'replies' => fn ($query) => $query
                    ->whereHas('user', fn ($user) => $user
                        ->whereNull('suspended_at')
                        ->whereNull('banned_at'))
                    ->with([
                        'user.profile.avatar',
                        'user.profile.profilePicture',
                        'replyTo.user',
                    ])
                    ->withCount('likes')
                    ->withExists([
                        'likes as liked_by_viewer' => fn ($likes) => $likes->where('user_id', $viewerId),
                    ]),
            ])
            ->withCount('likes')
            ->withExists([
                'likes as liked_by_viewer' => fn ($likes) => $likes->where('user_id', $viewerId),
            ])
            ->oldest('id')
            ->get();
    }

    #[Computed]
    public function commentMax(): int
    {
        return app(PostService::class)->commentBodyMax();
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

    public function toggleLike(int $postId): void
    {
        if ($postId !== $this->postId) {
            return;
        }

        app(PostService::class)->toggleLike($this->viewer, $this->post);

        unset($this->post);
    }

    public function toggleCommentLike(int $commentId): void
    {
        $comment = Comment::query()
            ->where('post_id', $this->postId)
            ->findOrFail($commentId);

        app(PostService::class)->toggleLike($this->viewer, $comment);

        unset($this->comments);
    }

    public function deletePost(int $postId): void
    {
        if ($postId !== $this->postId) {
            return;
        }

        app(PostService::class)->delete($this->viewer, $this->post);

        $this->redirect(route('feed.index'), navigate: true);
    }

    public function deleteComment(int $commentId): void
    {
        $comment = Comment::query()
            ->where('post_id', $this->postId)
            ->findOrFail($commentId);

        app(PostService::class)->deleteComment($this->viewer, $comment);

        unset($this->comments, $this->post);

        $this->dispatch('toast', message: 'Comment deleted.');
    }

    public function startReply(int $commentId): void
    {
        $this->replyingToId = $commentId;
        $this->replyBody = '';
        $this->resetValidation('replyBody');
    }

    public function cancelReply(): void
    {
        $this->replyingToId = null;
        $this->replyBody = '';
        $this->resetValidation('replyBody');
    }

    public function addComment(): void
    {
        $this->validate([
            'commentBody' => ['required', 'string', 'max:'.$this->commentMax],
        ], [
            'commentBody.required' => 'Write something first.',
        ]);

        try {
            app(PostService::class)->addComment(
                $this->viewer,
                $this->post,
                $this->commentBody,
                $this->commentAnonymous,
            );
        } catch (\InvalidArgumentException|\LogicException $exception) {
            $this->addError('commentBody', $exception->getMessage());

            return;
        }

        $this->reset('commentBody', 'commentAnonymous');
        unset($this->comments, $this->post);

        $this->dispatch('toast', message: 'Comment added.');
    }

    public function addReply(): void
    {
        if ($this->replyingToId === null) {
            return;
        }

        $target = Comment::query()
            ->where('post_id', $this->postId)
            ->findOrFail($this->replyingToId);

        $this->validate([
            'replyBody' => ['required', 'string', 'max:'.$this->commentMax],
        ], [
            'replyBody.required' => 'Write something first.',
        ]);

        try {
            app(PostService::class)->addComment(
                $this->viewer,
                $this->post,
                $this->replyBody,
                $this->replyAnonymous,
                $target,
            );
        } catch (\InvalidArgumentException|\LogicException $exception) {
            $this->addError('replyBody', $exception->getMessage());

            return;
        }

        $this->reset('replyBody', 'replyAnonymous', 'replyingToId');
        unset($this->comments, $this->post);

        $this->dispatch('toast', message: 'Reply added.');
    }

    public function expandComments(int $commentId): void
    {
        if (! in_array($commentId, $this->expandedComments, true)) {
            $this->expandedComments[] = $commentId;
        }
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
        unset($this->unlockUser, $this->viewer, $this->post, $this->comments);

        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Profile unlocked.');
    }
};
?>

<div>
    <header class="flex h-14 items-center gap-2 px-4 pt-safe">
        <a href="{{ route('feed.index') }}" class="icon-btn" aria-label="Go back" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m15 5-7 7 7 7" />
            </svg>
        </a>

        <h1 class="min-w-0 flex-1 truncate text-[17px] font-bold tracking-tight text-ink">Post</h1>
    </header>

    <main class="space-y-3 px-4 pb-52 pt-2">
        <x-post-card :post="$this->post" />

        <div class="flex items-center justify-between px-1 pt-2">
            <h2 class="text-[16px] font-bold tracking-tight text-ink">
                Comments
                <span class="ml-1 text-[13px] font-semibold text-muted">{{ \App\Support\Formats::count((int) ($this->post->comments_count ?? 0)) }}</span>
            </h2>
        </div>

        @if ($this->comments->isEmpty())
            <div class="card px-6 py-10 text-center">
                <h3 class="text-[17px] font-semibold text-ink">No comments yet</h3>
                <p class="mt-2 text-[14px] leading-relaxed text-muted">Start the conversation below.</p>
            </div>
        @else
            @foreach ($this->comments as $comment)
                <x-comment-item
                    :comment="$comment"
                    :expanded="in_array($comment->getKey(), $expandedComments, true)"
                    :replying-to-id="$replyingToId"
                    :reply-anonymous="$replyAnonymous"
                    wire:key="comment-{{ $comment->getKey() }}"
                />
            @endforeach
        @endif
    </main>

    <div
        class="fixed inset-x-0 z-30 mx-auto w-full max-w-[480px] px-4"
        style="bottom: calc(92px + env(safe-area-inset-bottom, 0px));"
    >
        <form wire:submit="addComment" class="rounded-card bg-white p-3 shadow-lift">
            <div class="flex items-start gap-2">
                @if ($commentAnonymous)
                    <x-anon-avatar :size="36" />
                @else
                    <x-user-avatar :user="$this->viewer" :size="36" />
                @endif

                <div class="min-w-0 flex-1">
                    <textarea
                        wire:model="commentBody"
                        rows="2"
                        maxlength="{{ $this->commentMax }}"
                        class="field field-area min-h-12 bg-surface py-2"
                        placeholder="Add a comment&hellip;"
                        aria-label="Add a comment"
                    ></textarea>

                    @error('commentBody')
                        <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="mt-2 flex items-center justify-between gap-2">
                <x-anonymous-toggle :on="$commentAnonymous" property="commentAnonymous" />

                <button
                    type="submit"
                    class="inline-flex h-10 items-center rounded-pill bg-accent px-5 text-[13px] font-semibold text-accent-ink transition active:scale-95"
                    wire:loading.attr="disabled"
                    wire:target="addComment"
                >
                    <span wire:loading.remove wire:target="addComment">Send</span>
                    <span wire:loading wire:target="addComment">Sending&hellip;</span>
                </button>
            </div>
        </form>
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
