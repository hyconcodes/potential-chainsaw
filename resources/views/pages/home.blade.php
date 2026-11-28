<?php

use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\ProfileLockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\Conversation;
use App\Models\School;
use App\Models\User;
use App\Services\ChatService;
use App\Services\DiscoveryService;
use App\Services\SettingsService;
use App\Services\UnlockService;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Discover')] class extends Component
{
    public string $schoolId = '';

    public string $ageMin = '';

    public string $ageMax = '';

    public string $distanceKm = '';

    public int $batch = 1;

    public ?int $unlockUserId = null;

    #[Computed]
    public function user(): \App\Models\User
    {
        return auth()->user()->fresh([
            'profile.school',
            'profile.avatar',
            'wallet',
            'unlocksMade',
            'blocksMade',
            'blocksReceived',
        ]);
    }

    #[Computed]
    public function pageSize(): int
    {
        return max(3, min(60, (int) app(SettingsService::class)->get('grid_page_size')));
    }

    /**
     * @return array{profiles: \Illuminate\Support\Collection<int, User>, has_more: bool}
     */
    #[Computed]
    public function discovery(): array
    {
        return app(DiscoveryService::class)->page(
            $this->user,
            [
                'school_id' => $this->schoolId !== '' ? (int) $this->schoolId : null,
                'age_min' => $this->ageMin !== '' ? (int) $this->ageMin : null,
                'age_max' => $this->ageMax !== '' ? (int) $this->ageMax : null,
                'distance_km' => $this->distanceKm !== '' ? (int) $this->distanceKm : null,
            ],
            $this->batch,
            $this->pageSize,
        );
    }

    /**
     * @return \Illuminate\Support\Collection<int, User>
     */
    #[Computed]
    public function profiles(): \Illuminate\Support\Collection
    {
        return $this->discovery['profiles'];
    }

    #[Computed]
    public function hasMore(): bool
    {
        return $this->discovery['has_more'];
    }

    /**
     * @return \Illuminate\Support\Collection<int, int>
     */
    #[Computed]
    public function conversationMap(): \Illuminate\Support\Collection
    {
        return Conversation::query()
            ->forUser($this->user)
            ->get(['id', 'user_one_id', 'user_two_id'])
            ->mapWithKeys(fn (Conversation $conversation): array => [
                $conversation->otherUserId($this->user) => $conversation->getKey(),
            ]);
    }

    /**
     * @return \Illuminate\Support\Collection<int, School>
     */
    #[Computed]
    public function schools(): \Illuminate\Support\Collection
    {
        return School::query()->active()->orderBy('name')->get();
    }

    #[Computed]
    public function walletBalance(): int
    {
        return (int) ($this->user->wallet?->total() ?? 0);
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

    #[Computed]
    public function hasViewerLocation(): bool
    {
        return $this->user->profile?->coordinates() !== null;
    }

    #[Computed]
    public function activeFilterCount(): int
    {
        $count = 0;

        if ($this->schoolId !== '') {
            $count++;
        }

        if ($this->ageMin !== '' || $this->ageMax !== '') {
            $count++;
        }

        if ($this->distanceKm !== '') {
            $count++;
        }

        return $count;
    }

    public function applyFilters(): void
    {
        $this->validate([
            'schoolId' => ['nullable', 'integer', 'exists:schools,id'],
            'ageMin' => ['nullable', 'integer', 'min:18', 'max:99'],
            'ageMax' => ['nullable', 'integer', 'min:18', 'max:99'],
            'distanceKm' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        if ($this->ageMin !== '' && $this->ageMax !== '' && (int) $this->ageMin > (int) $this->ageMax) {
            $this->addError('ageMax', 'Maximum age must be at least the minimum.');

            return;
        }

        $this->batch = 1;
        $this->refreshDiscovery();
        $this->dispatch('close-sheet');
    }

    public function clearFilters(): void
    {
        $this->reset('schoolId', 'ageMin', 'ageMax', 'distanceKm');
        $this->resetValidation();
        $this->batch = 1;
        $this->refreshDiscovery();
        $this->dispatch('close-sheet');
    }

    public function loadMore(): void
    {
        if ($this->hasMore) {
            $this->batch++;
            $this->refreshDiscovery();
        }
    }

    public function sayHi(int $userId): void
    {
        $recipient = User::query()->with('profile')->find($userId);

        if ($recipient === null) {
            return;
        }

        try {
            $conversation = app(ChatService::class)->sayHi($this->user, $recipient);
        } catch (ProfileLockedException) {
            $this->unlockUserId = $recipient->getKey();
            $this->dispatch('open-sheet', name: 'unlock');

            return;
        } catch (MessagingBlockedException|\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        session()->flash('push-prompt', true);

        $this->redirect(route('chats.show', $conversation), navigate: true);
    }

    public function unlockAndSayHi(): void
    {
        $owner = $this->unlockUser;

        if ($owner === null) {
            return;
        }

        try {
            app(UnlockService::class)->unlock($this->user, $owner);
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

        unset(
            $this->user,
            $this->discovery,
            $this->profiles,
            $this->hasMore,
            $this->conversationMap,
            $this->unlockUser,
        );

        try {
            $conversation = app(ChatService::class)->sayHi($this->user, $owner->fresh(['profile']));
        } catch (MessagingBlockedException|\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        $this->dispatch('close-sheet');

        session()->flash('push-prompt', true);

        $this->redirect(route('chats.show', $conversation), navigate: true);
    }

    private function refreshDiscovery(): void
    {
        unset($this->discovery, $this->profiles, $this->hasMore, $this->conversationMap);
    }
};
?>

@php
    $selectedSchool = $this->schoolId !== ''
        ? $this->schools->firstWhere('id', (int) $this->schoolId)
        : null;

    $ageLabel = match (true) {
        $this->ageMin !== '' && $this->ageMax !== '' => $this->ageMin.'–'.$this->ageMax,
        $this->ageMin !== '' => $this->ageMin.'+',
        $this->ageMax !== '' => 'Up to '.$this->ageMax,
        default => 'Age',
    };

    $distanceLabel = $this->distanceKm !== '' ? 'Within '.$this->distanceKm.' km' : 'Distance';
@endphp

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
                href="{{ $this->user->isAdmin() ? route('admin.dashboard') : route('profiles.show', $this->user->username) }}"
                class="icon-btn"
                aria-label="{{ $this->user->isAdmin() ? 'Admin dashboard' : 'Your profile' }}"
                wire:navigate
            >
                <x-user-avatar :user="$this->user" :size="34" />
            </a>
        </div>
    </header>

    <section class="px-4 pt-1">
        <h1 class="text-[28px] font-bold leading-tight tracking-tight text-ink">Discover</h1>
        <p class="mt-1 text-[14px] text-muted">Hey &#64;{{ $this->user->username }}, find someone new.</p>

        <div class="mt-4 flex items-center gap-2 overflow-x-auto pb-1">
            <button
                type="button"
                @class(['chip shrink-0', 'chip-on' => $this->schoolId !== ''])
                x-on:click="$dispatch('open-sheet', { name: 'filters' })"
            >
                {{ $selectedSchool?->name ?? 'School' }}
            </button>

            <button
                type="button"
                @class(['chip shrink-0', 'chip-on' => $this->ageMin !== '' || $this->ageMax !== ''])
                x-on:click="$dispatch('open-sheet', { name: 'filters' })"
            >
                {{ $ageLabel }}
            </button>

            <button
                type="button"
                @class(['chip shrink-0', 'chip-on' => $this->distanceKm !== ''])
                x-on:click="$dispatch('open-sheet', { name: 'filters' })"
            >
                {{ $distanceLabel }}
            </button>

            <button
                type="button"
                class="icon-btn ml-auto shrink-0"
                aria-label="Filters"
                x-on:click="$dispatch('open-sheet', { name: 'filters' })"
            >
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M4 7h10M18 7h2M4 17h4M12 17h8" />
                    <circle cx="16" cy="7" r="2" />
                    <circle cx="10" cy="17" r="2" />
                </svg>

                @if ($this->activeFilterCount > 0)
                    <span class="absolute -right-1 -top-1 grid size-5 place-items-center rounded-full bg-accent text-[10px] font-bold text-accent-ink">
                        {{ $this->activeFilterCount }}
                    </span>
                @endif
            </button>
        </div>
    </section>

    <main class="mt-3">
        @if ($this->profiles->isEmpty())
            <div class="card mx-4 px-6 py-14 text-center">
                <div class="mx-auto grid size-14 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="11" cy="11" r="6.5" />
                        <path d="m16 16 4 4" />
                    </svg>
                </div>

                <h2 class="mt-4 text-[18px] font-semibold text-ink">No one here yet</h2>
                <p class="mt-2 text-[14px] leading-relaxed text-muted">
                    @if ($this->activeFilterCount > 0)
                        No matches for these filters. Try a different school, age or distance.
                    @else
                        As more students join your campus, they will show up here.
                    @endif
                </p>

                @if ($this->activeFilterCount > 0)
                    <button type="button" class="btn btn-secondary mt-5" wire:click="clearFilters">Clear filters</button>
                @endif
            </div>
        @else
            <div class="grid grid-cols-3 gap-2 px-4">
                @foreach ($this->profiles as $profileUser)
                    <x-profile-card
                        :user="$profileUser"
                        :distance-label="$profileUser->distance_label"
                        :has-conversation="$this->conversationMap->has($profileUser->getKey())"
                        wire:key="card-{{ $profileUser->getKey() }}"
                    />
                @endforeach
            </div>

            @if ($this->hasMore)
                <div wire:intersect="loadMore" class="h-px" aria-hidden="true"></div>

                <div wire:loading wire:target="loadMore" class="mt-2 grid grid-cols-3 gap-2 px-4">
                    @for ($i = 0; $i < 3; $i++)
                        <div class="rounded-tile bg-white p-1.5 shadow-soft" aria-hidden="true">
                            <div class="aspect-square w-full animate-pulse rounded-tile bg-chip"></div>
                            <div class="mt-1.5 h-3 w-2/3 animate-pulse rounded-pill bg-chip"></div>
                            <div class="mt-1 h-12 animate-pulse rounded-thumb bg-chip"></div>
                            <div class="mt-1.5 h-9 animate-pulse rounded-pill bg-chip"></div>
                        </div>
                    @endfor
                </div>
            @else
                <p class="py-6 text-center text-[13px] text-muted">You&rsquo;re all caught up.</p>
            @endif
        @endif
    </main>

    <x-sheet name="filters" title="Filter discovery">
        <form wire:submit="applyFilters" class="mt-4 space-y-4">
            <div>
                <label for="filter-school" class="text-[13px] font-semibold text-ink">School</label>
                <select id="filter-school" wire:model="schoolId" class="field mt-2">
                    <option value="">All schools</option>
                    @foreach ($this->schools as $school)
                        <option value="{{ $school->getKey() }}">{{ $school->name }}</option>
                    @endforeach
                </select>
                @error('schoolId') <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <span class="text-[13px] font-semibold text-ink">Age range</span>
                <div class="mt-2 grid grid-cols-2 gap-3">
                    <div>
                        <input type="number" inputmode="numeric" min="18" max="99" wire:model="ageMin" class="field" placeholder="18" aria-label="Minimum age">
                        @error('ageMin') <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <input type="number" inputmode="numeric" min="18" max="99" wire:model="ageMax" class="field" placeholder="99" aria-label="Maximum age">
                        @error('ageMax') <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>
            </div>

            <div>
                <label for="filter-distance" class="text-[13px] font-semibold text-ink">Distance</label>
                <select id="filter-distance" wire:model="distanceKm" class="field mt-2" @disabled(! $this->hasViewerLocation)>
                    <option value="">Any distance</option>
                    @foreach ([1, 5, 10, 25, 50, 100, 250] as $option)
                        <option value="{{ $option }}">Within {{ $option }} km</option>
                    @endforeach
                </select>

                @if (! $this->hasViewerLocation)
                    <p class="mt-1 text-[13px] text-muted">Add a campus location to your profile to filter by distance.</p>
                @endif

                @error('distanceKm') <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
            </div>

            <div class="flex gap-3 pt-1">
                <button type="button" class="btn btn-secondary flex-1" wire:click="clearFilters">Clear</button>
                <x-ui.button type="submit" class="flex-1" wire:loading.attr="disabled" wire:target="applyFilters">
                    <span wire:loading.remove wire:target="applyFilters">Apply</span>
                    <span wire:loading wire:target="applyFilters">Applying&hellip;</span>
                </x-ui.button>
            </div>
        </form>
    </x-sheet>

    <x-sheet name="unlock" title="Unlock this profile">
        @if ($this->unlockUser)
            @php($owner = $this->unlockUser)

            <div class="mt-4 flex items-center gap-4">
                <x-user-avatar :user="$owner" :size="64" />

                <div class="min-w-0">
                    <h3 class="truncate text-[18px] font-bold tracking-tight text-ink">&#64;{{ $owner->username }}</h3>
                    <p class="mt-1 text-[13px] text-muted">
                        {{ $owner->profile?->age() }} &middot; {{ $owner->profile?->locationLabel() ?? 'Campus' }}
                    </p>
                </div>
            </div>

            <p class="mt-4 text-[14px] leading-relaxed text-muted">
                See their photos and full profile, then say hi for free. One payment, permanent for you.
            </p>

            <div class="mt-4 flex items-center justify-between gap-3">
                <x-coin-pill :amount="$this->unlockPrice" />
                <span class="text-[13px] font-medium text-muted">Your balance: {{ number_format($this->walletBalance) }}</span>
            </div>

            <div class="mt-5 space-y-3">
                @if (! $this->user->hasSubscribed())
                    <a href="{{ route('plans') }}" class="btn" wire:navigate>Get coins to continue</a>
                @elseif ($this->walletBalance < $this->unlockPrice)
                    <a href="{{ route('plans') }}" class="btn" wire:navigate>Top up coins</a>
                @else
                    <x-ui.button type="button" wire:click="unlockAndSayHi" wire:loading.attr="disabled" wire:target="unlockAndSayHi">
                        <span wire:loading.remove wire:target="unlockAndSayHi">Unlock for {{ number_format($this->unlockPrice) }} coins</span>
                        <span wire:loading wire:target="unlockAndSayHi">Unlocking&hellip;</span>
                    </x-ui.button>
                @endif

                <button type="button" class="btn btn-secondary" x-on:click="$dispatch('close-sheet')">Not now</button>
            </div>
        @endif
    </x-sheet>
</div>
