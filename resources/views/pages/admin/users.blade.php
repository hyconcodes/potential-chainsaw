<?php

use App\Livewire\AdminComponent;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Users')] class extends AdminComponent
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public ?int $editingUserId = null;

    public string $newUsername = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return User::query()
            ->with('profile')
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('username', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('name', 'like', $term);
                });
            })
            ->when($this->status === 'active', fn ($query) => $query
                ->whereNull('suspended_at')
                ->whereNull('banned_at'))
            ->when($this->status === 'warned', fn ($query) => $query
                ->whereNotNull('warned_at'))
            ->when($this->status === 'suspended', fn ($query) => $query->whereNotNull('suspended_at'))
            ->when($this->status === 'banned', fn ($query) => $query->whereNotNull('banned_at'))
            ->latest('id')
            ->paginate(20);
    }

    #[Computed]
    public function suspendedCount(): int
    {
        return User::query()->whereNotNull('suspended_at')->count();
    }

    #[Computed]
    public function bannedCount(): int
    {
        return User::query()->whereNotNull('banned_at')->count();
    }

    public function startEditing(int $userId): void
    {
        $user = User::query()->findOrFail($userId);

        try {
            Gate::authorize('changeUsername', $user);
        } catch (AuthorizationException) {
            $this->dispatch('toast', message: 'You cannot change that account.');

            return;
        }

        $this->editingUserId = $user->getKey();
        $this->newUsername = $user->username;
        $this->resetValidation('newUsername');
    }

    public function cancelEditing(): void
    {
        $this->reset('editingUserId', 'newUsername');
        $this->resetValidation('newUsername');
    }

    public function saveUsername(ModerationService $moderation): void
    {
        if ($this->editingUserId === null) {
            return;
        }

        $user = User::query()->findOrFail($this->editingUserId);

        $this->newUsername = strtolower(trim($this->newUsername));

        $this->validate([
            'newUsername' => [
                'required',
                'string',
                'min:3',
                'max:20',
                'regex:/^[a-z0-9_]+$/',
                Rule::notIn(['admin', 'barnee', 'help', 'login', 'me', 'register', 'support', 'u']),
                Rule::unique('users', 'username')->ignore($user->getKey()),
            ],
        ], [
            'newUsername.regex' => 'Use letters, numbers and underscores only.',
        ]);

        try {
            $moderation->changeUsername($user, $this->newUsername, auth()->user());
        } catch (AuthorizationException) {
            $this->dispatch('toast', message: 'You cannot change that account.');

            return;
        } catch (\InvalidArgumentException $exception) {
            $this->addError('newUsername', $exception->getMessage());

            return;
        }

        $this->cancelEditing();
        unset($this->users);

        $this->dispatch('toast', message: 'Username updated.');
    }

    public function warn(int $userId, ModerationService $moderation): void
    {
        $this->act($userId, 'Account warned.', function (User $user) use ($moderation): void {
            $moderation->warnUser($user, auth()->user());
        });
    }

    public function suspend(int $userId, ModerationService $moderation): void
    {
        $this->act($userId, 'Account suspended.', function (User $user) use ($moderation): void {
            $moderation->suspend($user, auth()->user());
        });
    }

    public function ban(int $userId, ModerationService $moderation): void
    {
        $this->act($userId, 'Account banned.', function (User $user) use ($moderation): void {
            $moderation->ban($user, auth()->user());
        });
    }

    public function reinstate(int $userId, ModerationService $moderation): void
    {
        $this->act($userId, 'Account reinstated.', function (User $user) use ($moderation): void {
            $moderation->reinstate($user, auth()->user());
        });
    }

    private function act(int $userId, string $success, callable $action): void
    {
        $user = User::query()->findOrFail($userId);

        try {
            $action($user);
        } catch (AuthorizationException) {
            $this->dispatch('toast', message: 'You cannot act on this account.');

            return;
        } catch (\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        unset($this->users, $this->suspendedCount, $this->bannedCount);

        $this->dispatch('toast', message: $success);
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Users</h1>
            <p class="mt-1 max-w-2xl text-[15px] leading-relaxed text-muted">
                Search members, change a username, or suspend and ban accounts. Suspended and banned members are logged out and cannot sign in until reinstated.
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <span class="chip bg-danger/10 text-danger">{{ number_format($this->suspendedCount) }} suspended</span>
            <span class="chip bg-danger/10 text-danger">{{ number_format($this->bannedCount) }} banned</span>
        </div>
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        <div class="min-w-0 flex-1">
            <label for="user-search" class="sr-only">Search users</label>

            <input
                id="user-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                class="field"
                placeholder="Search username, email or name"
                autocomplete="off"
            >
        </div>

        <div>
            <label for="user-status" class="sr-only">Status</label>

            <select id="user-status" wire:model.live="status" class="field w-48">
                <option value="">All statuses</option>
                <option value="active">Active</option>
                <option value="warned">Warned</option>
                <option value="suspended">Suspended</option>
                <option value="banned">Banned</option>
            </select>
        </div>
    </div>

    <div class="mt-4">
        @if ($this->users->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="8" r="4" />
                        <path d="M4 21a8 8 0 0 1 16 0" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">
                    {{ trim($search) === '' && $status === '' ? 'No members yet' : 'No matching members' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' && $status === '' ? 'New accounts will appear here after registration.' : 'Try another search or status filter.' }}
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[56rem]">
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th>Status</th>
                                <th>Joined</th>
                                <th><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($this->users as $user)
                                <tr wire:key="user-{{ $user->getKey() }}" class="align-top">
                                    <td>
                                        <p class="font-semibold text-ink">&#64;{{ $user->username }}</p>
                                        <p class="text-[12px] text-muted">{{ $user->name }} &middot; {{ $user->email }}</p>

                                        @if ($editingUserId === $user->getKey())
                                            <form wire:submit="saveUsername" class="mt-2 flex flex-wrap items-start gap-2">
                                                <div class="w-48">
                                                    <label for="username-{{ $user->getKey() }}" class="sr-only">New username</label>

                                                    <input
                                                        id="username-{{ $user->getKey() }}"
                                                        type="text"
                                                        wire:model="newUsername"
                                                        class="field h-10 text-[13px]"
                                                        autocomplete="off"
                                                    >

                                                    @error('newUsername')
                                                        <p class="mt-1 text-[12px] font-medium text-danger">{{ $message }}</p>
                                                    @enderror
                                                </div>

                                                <button type="submit" class="btn btn-primary h-10 w-auto px-4 text-[13px]" wire:loading.attr="disabled">
                                                    Save
                                                </button>

                                                <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[13px]" wire:click="cancelEditing">
                                                    Cancel
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                    <td>
                                        <span @class([
                                            'inline-flex items-center gap-1.5 text-[13px] font-medium',
                                            'text-danger' => $user->isBanned() || $user->isSuspended(),
                                            'text-muted' => $user->isActive(),
                                        ])>
                                            <span @class([
                                                'size-2 rounded-pill',
                                                'bg-danger' => $user->isBanned() || $user->isSuspended(),
                                                'bg-success' => $user->isActive(),
                                            ]) aria-hidden="true"></span>
                                            {{ $user->isBanned() ? 'Banned' : ($user->isSuspended() ? 'Suspended' : 'Active') }}
                                        </span>

                                        @if ($user->warned_at !== null)
                                            <p class="mt-1 text-[12px] text-muted">Warned {{ $user->warned_at->format('j M Y') }}</p>
                                        @endif

                                        @if ($user->isAdmin())
                                            <p class="mt-1 text-[12px] text-muted">Admin</p>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-[13px] text-muted">
                                        {{ $user->created_at?->format('j M Y') }}
                                    </td>
                                    <td class="text-right">
                                        @if (! $user->isAdmin() && ! $user->is(auth()->user()))
                                            <div class="flex flex-wrap justify-end gap-2">
                                                @if ($editingUserId !== $user->getKey())
                                                    <button type="button" class="text-[13px] font-semibold text-brand-soft-ink" wire:click="startEditing({{ $user->getKey() }})">
                                                        Change username
                                                    </button>
                                                @endif

                                                @if ($user->isActive())
                                                    <button
                                                        type="button"
                                                        class="text-[13px] font-semibold text-brand-soft-ink"
                                                        wire:click="warn({{ $user->getKey() }})"
                                                    >
                                                        Warn
                                                    </button>

                                                    <button
                                                        type="button"
                                                        class="text-[13px] font-semibold text-danger"
                                                        wire:click="suspend({{ $user->getKey() }})"
                                                        wire:confirm="Suspend this account? They will be logged out and cannot log in until reinstated."
                                                    >
                                                        Suspend
                                                    </button>

                                                    <button
                                                        type="button"
                                                        class="text-[13px] font-semibold text-danger"
                                                        wire:click="ban({{ $user->getKey() }})"
                                                        wire:confirm="Ban this account? They will be logged out and cannot log in until reinstated."
                                                    >
                                                        Ban
                                                    </button>
                                                @else
                                                    <button
                                                        type="button"
                                                        class="text-[13px] font-semibold text-brand-soft-ink"
                                                        wire:click="reinstate({{ $user->getKey() }})"
                                                    >
                                                        Reinstate
                                                    </button>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-[13px] text-muted">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $this->users->links() }}
            </div>
        @endif
    </div>
</div>
