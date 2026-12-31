<?php

use App\Models\Crush;
use App\Models\Media;
use App\Services\MediaService;
use App\Services\SettingsService;
use App\Support\MediaVisibility;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Me')] class extends Component
{
    /**
     * The signed-in member, freshly loaded so the page reacts to edits.
     */
    #[Computed]
    public function user(): \App\Models\User
    {
        return auth()->user()->fresh(['profile.school', 'profile.avatar', 'wallet']);
    }

    #[Computed]
    public function profile(): ?\App\Models\Profile
    {
        return $this->user->profile;
    }

    #[Computed]
    public function unreadNotifications(): int
    {
        return $this->user->visibleUnreadCount();
    }

    #[Computed]
    public function pendingCrushCount(): int
    {
        return Crush::query()->pending()->receivedBy($this->user)->count();
    }

    #[Computed]
    public function withdrawEnabled(): bool
    {
        return (bool) app(SettingsService::class)->get('withdraw_enabled');
    }

    #[Computed]
    public function campusEnabled(): bool
    {
        return (bool) app(SettingsService::class)->get('campus_verification_enabled');
    }

    /**
     * @return Collection<int, Media>
     */
    #[Computed]
    public function media(): Collection
    {
        return app(MediaVisibility::class)->approvedMedia($this->user);
    }

    public function makeProfilePicture(int $mediaId, MediaService $media): void
    {
        $item = Media::query()->findOrFail($mediaId);

        $media->setProfilePicture($this->user, $item);

        unset($this->user, $this->media);

        $this->dispatch('toast', message: 'Profile picture updated.');
    }
};
?>

<div>
    <header class="flex h-14 items-center justify-between px-4 pt-safe">
        <x-brand-mark :size="36" :with-name="true" />

        <a
            href="{{ $this->user->isAdmin() ? route('admin.dashboard') : route('profiles.show', $this->user->username) }}"
            class="icon-btn"
            aria-label="{{ $this->user->isAdmin() ? 'Admin dashboard' : 'View my profile' }}"
            wire:navigate
        >
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 12h16M13 5l7 7-7 7" />
            </svg>
        </a>
    </header>

    <section class="wash px-6 pb-8 pt-2">
        <div class="flex items-center gap-4">
            <x-user-avatar :user="$this->user" :size="80" />

            <div class="min-w-0">
                <h1 class="truncate text-[24px] font-bold leading-tight tracking-tight text-ink">&#64;{{ $this->user->username }}</h1>
                <p class="mt-1 truncate text-[15px] text-muted">{{ $this->user->email }}</p>
            </div>
        </div>

        <div class="mt-4 flex flex-wrap gap-2">
            <span class="chip">{{ $this->user->role->label() }}</span>

            @if ($this->profile)
                <span class="chip">{{ $this->profile->isIncognito() ? 'Incognito' : 'Visible' }}</span>

                @if ($this->profile->school)
                    <span class="chip">{{ $this->profile->school->name }}</span>
                @endif

                @if ($this->campusEnabled && $this->user->isCampusVerified())
                    <span class="chip bg-success/10 text-success">
                        <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <path d="m5 13 4 4L19 7" />
                        </svg>
                        Campus verified
                    </span>
                @endif
            @endif
        </div>
    </section>

    <main class="space-y-3 px-4 pt-4">
        @if ($this->profile)
            <a href="{{ route('profiles.show', $this->user->username) }}" class="card flex items-center gap-4 p-5" wire:navigate>
                <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="3.5" />
                        <path d="M5 20a7 7 0 0 1 14 0" />
                    </svg>
                </div>

                <div class="min-w-0 flex-1">
                    <h2 class="text-[18px] font-semibold text-ink">Your profile</h2>
                    <p class="mt-1 text-[14px] text-muted">
                        @if ($this->profile->isIncognito())
                            Incognito. Hidden from Discover, still visible on your profile and in the feed.
                        @else
                            Visible. Your profile can appear in Discover.
                        @endif
                    </p>
                </div>

                <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </a>

            <div class="card p-5">
                <div class="flex items-center justify-between gap-3">
                    <h2 class="text-[18px] font-semibold text-ink">Photos</h2>
                    <span class="chip">{{ $this->media->count() }}</span>
                </div>

                @if ($this->media->isEmpty())
                    <p class="mt-2 text-[14px] leading-relaxed text-muted">
                        No approved media yet. Add photos from your profile page.
                    </p>
                @else
                    <div class="mt-4 grid grid-cols-3 gap-2">
                        @foreach ($this->media as $item)
                            <div class="relative aspect-square overflow-hidden rounded-tile bg-chip">
                                <x-user-media :media="$item" class="size-full" />

                                @if ($item->is_profile_picture)
                                    <span class="absolute left-1.5 top-1.5 rounded-pill bg-white/90 px-2 py-0.5 text-[10px] font-bold uppercase tracking-wide text-ink">Profile</span>
                                @elseif ($item->isPhoto())
                                    <button
                                        type="button"
                                        class="absolute bottom-1.5 left-1.5 rounded-pill bg-white/90 px-2 py-1 text-[10px] font-bold text-ink"
                                        wire:click="makeProfilePicture({{ $item->id }})"
                                    >
                                        Make profile
                                    </button>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        <a href="{{ route('notifications.index') }}" class="card flex items-center gap-4 p-5" wire:navigate>
            <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 9a6 6 0 1 0-12 0c0 5-2 6-2 6h16s-2-1-2-6" />
                    <path d="M10.5 19a2 2 0 0 0 3 0" />
                </svg>
            </div>

            <div class="min-w-0 flex-1">
                <h2 class="text-[18px] font-semibold text-ink">Notifications</h2>
                <p class="mt-1 text-[14px] text-muted">
                    {{ $this->unreadNotifications > 0 ? $this->unreadNotifications.' unread' : 'You are all caught up' }}
                </p>
            </div>

            <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m9 6 6 6-6 6" />
            </svg>
        </a>

        <a href="{{ route('crushes.index') }}" class="card flex items-center gap-4 p-5" wire:navigate>
            <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 20s-7-4.4-7-9.5A4.5 4.5 0 0 1 12 7a4.5 4.5 0 0 1 7 3.5C19 15.6 12 20 12 20Z" />
                </svg>
            </div>

            <div class="min-w-0 flex-1">
                <h2 class="text-[18px] font-semibold text-ink">Crushes</h2>
                <p class="mt-1 text-[14px] text-muted">
                    {{ $this->pendingCrushCount > 0 ? $this->pendingCrushCount.' waiting for your answer' : 'Accept, decline and see who sent you one' }}
                </p>
            </div>

            @if ($this->pendingCrushCount > 0)
                <span class="grid h-6 min-w-6 shrink-0 place-items-center rounded-pill bg-danger px-2 text-[11px] font-bold text-white">
                    {{ $this->pendingCrushCount }}
                </span>
            @endif

            <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m9 6 6 6-6 6" />
            </svg>
        </a>

        <a href="{{ route('wallet') }}" class="card flex items-center gap-4 p-5" wire:navigate>
            <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M4 7.5A2.5 2.5 0 0 1 6.5 5H18a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H6.5A2.5 2.5 0 0 1 4 16.5v-9Z" />
                    <path d="M4 8.5h13M16 12.5h4" />
                </svg>
            </div>

            <div class="min-w-0 flex-1">
                <h2 class="text-[18px] font-semibold text-ink">Wallet</h2>
                <p class="mt-1 text-[14px] text-muted">
                    @if ($this->withdrawEnabled)
                        Transfer coins, withdraw earnings and see your history
                    @else
                        Transfer coins and see your history
                    @endif
                </p>
            </div>

            <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m9 6 6 6-6 6" />
            </svg>
        </a>

        <a href="{{ route('plans') }}" class="card flex items-center gap-4 p-5" wire:navigate>
            <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-coin-soft text-coin-ink" aria-hidden="true">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="8.5" />
                    <path d="M12 7.5v9M9.5 9.8h5M9.5 14.2h5" />
                </svg>
            </div>

            <div class="min-w-0 flex-1">
                <h2 class="text-[18px] font-semibold text-ink">Coins and plans</h2>
                <p class="mt-1 text-[14px] text-muted">
                    {{ number_format($this->user->wallet?->total() ?? 0) }} coins in your wallet
                </p>
            </div>

            <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m9 6 6 6-6 6" />
            </svg>
        </a>

        <a href="{{ route('settings') }}" class="card flex items-center gap-4 p-5" wire:navigate>
            <div class="grid size-12 shrink-0 place-items-center rounded-pill bg-chip text-ink" aria-hidden="true">
                <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="3" />
                    <path d="M19.4 15a1.7 1.7 0 0 0 .3 1.9l.1.1a2 2 0 1 1-2.8 2.8l-.1-.1a1.7 1.7 0 0 0-1.9-.3 1.7 1.7 0 0 0-1 1.5V21a2 2 0 1 1-4 0v-.1a1.7 1.7 0 0 0-1.1-1.5 1.7 1.7 0 0 0-1.9.3l-.1.1a2 2 0 1 1-2.8-2.8l.1-.1a1.7 1.7 0 0 0 .3-1.9 1.7 1.7 0 0 0-1.5-1H3a2 2 0 1 1 0-4h.1a1.7 1.7 0 0 0 1.5-1.1 1.7 1.7 0 0 0-.3-1.9l-.1-.1a2 2 0 1 1 2.8-2.8l.1.1a1.7 1.7 0 0 0 1.9.3H9a1.7 1.7 0 0 0 1-1.5V3a2 2 0 1 1 4 0v.1a1.7 1.7 0 0 0 1 1.5 1.7 1.7 0 0 0 1.9-.3l.1-.1a2 2 0 1 1 2.8 2.8l-.1.1a1.7 1.7 0 0 0-.3 1.9V9a1.7 1.7 0 0 0 1.5 1H21a2 2 0 1 1 0 4h-.1a1.7 1.7 0 0 0-1.5 1Z" />
                </svg>
            </div>

            <div class="min-w-0 flex-1">
                <h2 class="text-[18px] font-semibold text-ink">Settings</h2>
                <p class="mt-1 text-[14px] text-muted">PIN, notifications and account controls</p>
            </div>

            <svg class="size-5 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="m9 6 6 6-6 6" />
            </svg>
        </a>

        <form method="POST" action="{{ route('logout') }}">
            @csrf

            <button type="submit" class="btn btn-secondary">Log out</button>
        </form>
    </main>
</div>
