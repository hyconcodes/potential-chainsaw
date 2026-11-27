<?php

use App\Enums\MediaType;
use App\Models\Post;
use App\Models\User;
use App\Services\MediaService;
use App\Services\PostService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

new #[Title('New post')] class extends Component
{
    use WithFileUploads;

    public string $body = '';

    public bool $anonymous = false;

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $photoUploads = [];

    /** @var \Livewire\Features\SupportFileUploads\TemporaryUploadedFile|null */
    public $videoUpload = null;

    public ?int $quotedPostId = null;

    public function mount(?int $quote = null): void
    {
        $quote ??= request()->integer('quote') ?: null;

        if ($quote === null) {
            return;
        }

        $quoted = Post::query()->with('user')->find($quote);

        if ($quoted !== null && ! auth()->user()->isBlockedWith($quoted->user)) {
            $this->quotedPostId = $quoted->getKey();
        }
    }

    #[Computed]
    public function viewer(): User
    {
        return auth()->user()->fresh(['profile.avatar', 'profile.profilePicture']);
    }

    #[Computed]
    public function quotedPost(): ?Post
    {
        if ($this->quotedPostId === null) {
            return null;
        }

        return Post::query()
            ->with([
                'user.profile.avatar',
                'user.profile.profilePicture',
                'media',
            ])
            ->find($this->quotedPostId);
    }

    #[Computed]
    public function bodyMax(): int
    {
        return app(PostService::class)->bodyMax();
    }

    #[Computed]
    public function maxImages(): int
    {
        return app(PostService::class)->maxImages();
    }

    #[Computed]
    public function maxVideos(): int
    {
        return app(PostService::class)->maxVideos();
    }

    #[Computed]
    public function maxPhotoKilobytes(): int
    {
        return app(MediaService::class)->maxPhotoKilobytes();
    }

    #[Computed]
    public function maxVideoKilobytes(): int
    {
        return app(MediaService::class)->maxVideoKilobytes();
    }

    public function post(MediaService $mediaService): void
    {
        $this->resetValidation();

        $this->validate([
            'body' => ['nullable', 'string', 'max:'.$this->bodyMax],
            'photoUploads.*' => ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.$this->maxPhotoKilobytes],
            'videoUpload' => ['nullable', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:'.$this->maxVideoKilobytes],
        ]);

        $body = trim($this->body);
        $photoCount = count($this->photoUploads);
        $videoCount = $this->videoUpload !== null ? 1 : 0;

        if ($photoCount > $this->maxImages) {
            $this->addError('photoUploads', 'You can add up to '.$this->maxImages.' images.');

            return;
        }

        if ($videoCount > $this->maxVideos) {
            $this->addError('videoUpload', 'You can add up to '.$this->maxVideos.' video.');

            return;
        }

        if ($photoCount > 0 && $videoCount > 0) {
            $this->addError('photoUploads', 'Choose either images or one video, not both.');

            return;
        }

        if ($this->quotedPostId !== null && $body === '') {
            $this->addError('body', 'Add a comment to your repost.');

            return;
        }

        if ($this->quotedPostId === null && $body === '' && $photoCount === 0 && $videoCount === 0) {
            $this->addError('body', 'Write something or add media.');

            return;
        }

        $stored = [];

        foreach ($this->photoUploads as $file) {
            $stored[] = $mediaService->store($this->viewer, $file, MediaType::Photo);
        }

        if ($this->videoUpload !== null) {
            $stored[] = $mediaService->store($this->viewer, $this->videoUpload, MediaType::Video);
        }

        try {
            $post = app(PostService::class)->create(
                $this->viewer,
                $body,
                $this->anonymous,
                $this->quotedPost,
                $stored,
            );
        } catch (\Throwable $exception) {
            foreach ($stored as $item) {
                $mediaService->delete($this->viewer, $item);
            }

            if ($exception instanceof \InvalidArgumentException) {
                $this->addError('body', $exception->getMessage());

                return;
            }

            throw $exception;
        }

        $this->redirect(route('posts.show', $post), navigate: true);
    }

    public function removePhoto(int $index): void
    {
        unset($this->photoUploads[$index]);

        $this->photoUploads = array_values($this->photoUploads);
    }

    public function removeVideo(): void
    {
        $this->videoUpload = null;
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

        <h1 class="min-w-0 flex-1 truncate text-[17px] font-bold tracking-tight text-ink">New post</h1>

        <span class="text-[13px] text-muted">&#64;{{ $this->viewer->username }}</span>
    </header>

    <form wire:submit="post" class="px-4 pt-2">
        <div class="flex items-start gap-3">
            @if ($anonymous)
                <x-anon-avatar :size="44" />
            @else
                <x-user-avatar :user="$this->viewer" :size="44" />
            @endif

            <div class="min-w-0 flex-1">
                <textarea
                    wire:model.live.debounce.300ms="body"
                    rows="5"
                    maxlength="{{ $this->bodyMax }}"
                    placeholder="What&rsquo;s happening on campus?"
                    class="field field-area min-h-32 w-full resize-none border-0 bg-transparent px-0 text-[17px] leading-relaxed focus:bg-transparent"
                    aria-label="Post text"
                    x-data
                    x-init="$el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px'"
                    x-on:input="$el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px'"
                ></textarea>

                @error('body')
                    <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p>
                @enderror

                <div class="mt-1 flex justify-end">
                    <span class="text-[12px] text-muted" x-data x-text="($wire.body?.length ?? 0) + '/{{ $this->bodyMax }}'"></span>
                </div>
            </div>
        </div>

        @if ($this->quotedPost)
            <div class="mt-3 rounded-tile bg-surface p-3">
                <x-author :item="$this->quotedPost" :size="28" :with-time="false" :link="false" />

                @if ($this->quotedPost->body)
                    <p class="mt-2 line-clamp-3 text-[13px] leading-relaxed text-muted">{{ $this->quotedPost->body }}</p>
                @endif

                @if ($this->quotedPost->media->isNotEmpty())
                    <p class="mt-2 text-[12px] font-medium text-muted">{{ $this->quotedPost->media->count() }} media</p>
                @endif
            </div>
        @endif

        @if (count($photoUploads) > 0)
            <div class="mt-3 grid grid-cols-2 gap-1.5">
                @foreach ($photoUploads as $index => $photo)
                    <div class="relative aspect-square overflow-hidden rounded-thumb bg-chip">
                        <img src="{{ $photo->temporaryUrl() }}" alt="" class="size-full object-cover">

                        <button
                            type="button"
                            wire:click="removePhoto({{ $index }})"
                            class="absolute right-1.5 top-1.5 grid size-8 place-items-center rounded-full bg-ink/70 text-white"
                            aria-label="Remove photo"
                        >
                            <span aria-hidden="true">&times;</span>
                        </button>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($videoUpload)
            <div class="relative mt-3 overflow-hidden rounded-thumb bg-chip">
                <video src="{{ $videoUpload->temporaryUrl() }}" class="aspect-video w-full object-cover" controls playsinline preload="metadata"></video>

                <button
                    type="button"
                    wire:click="removeVideo"
                    class="absolute right-1.5 top-1.5 grid size-8 place-items-center rounded-full bg-ink/70 text-white"
                    aria-label="Remove video"
                >
                    <span aria-hidden="true">&times;</span>
                </button>
            </div>
        @endif

        @error('photoUploads')
            <p class="mt-2 text-[13px] font-medium text-danger">{{ $message }}</p>
        @enderror

        @error('videoUpload')
            <p class="mt-2 text-[13px] font-medium text-danger">{{ $message }}</p>
        @enderror

        <div class="mt-4 flex flex-wrap items-center gap-2">
            <label class="chip cursor-pointer gap-2">
                <input type="file" wire:model="photoUploads" multiple accept="image/*" class="sr-only">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <rect x="3.5" y="4.5" width="17" height="15" rx="3" />
                    <circle cx="9" cy="10" r="1.5" />
                    <path d="m4 17 5-5 4 4 2-2 5 4" />
                </svg>
                Images {{ count($photoUploads) }}/{{ $this->maxImages }}
            </label>

            @if ($this->maxVideos > 0)
                <label class="chip cursor-pointer gap-2">
                    <input type="file" wire:model="videoUpload" accept="video/mp4,video/quicktime,video/webm" class="sr-only">
                    <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <rect x="3.5" y="5.5" width="13" height="13" rx="2.5" />
                        <path d="m16.5 10 4-2.5v9l-4-2.5" />
                    </svg>
                    Video {{ $videoUpload ? '1/1' : '0/1' }}
                </label>
            @endif
        </div>

        <div class="mt-4 flex items-center justify-between gap-3 rounded-card bg-white p-4 shadow-soft">
            <div class="min-w-0">
                <x-anonymous-toggle :on="$anonymous" property="anonymous" />

                @if ($anonymous)
                    <p class="mt-2 text-[12px] leading-relaxed text-muted">Posting anonymously. Only you can see this is yours.</p>
                @endif
            </div>

            <x-ui.button type="submit" class="!h-11 !w-auto shrink-0 px-5" wire:loading.attr="disabled" wire:target="post">
                <span wire:loading.remove wire:target="post">Post</span>
                <span wire:loading wire:target="post">Posting&hellip;</span>
            </x-ui.button>
        </div>
    </form>
</div>
