<?php

use App\Livewire\AdminComponent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SchoolVerificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('School verifications')] class extends AdminComponent
{
    public string $search = '';

    /**
     * Members whose school email has been verified.
     *
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function verifications(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return User::query()
            ->whereNotNull('school_verified_at')
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('username', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('school_email', 'like', $term);
                });
            })
            ->with(['profile.school'])
            ->latest('school_verified_at')
            ->paginate(20);
    }

    #[Computed]
    public function verifiedCount(): int
    {
        return User::query()->whereNotNull('school_verified_at')->count();
    }

    public function revoke(int $userId, SchoolVerificationService $school, AuditLogger $audit): void
    {
        $user = User::query()->findOrFail($userId);

        $school->revoke($user, $audit);

        unset($this->verifications, $this->verifiedCount);

        $this->dispatch('toast', message: 'Verification revoked for @'.$user->username.'.');
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">School verifications</h1>
            <p class="mt-1 max-w-2xl text-[15px] leading-relaxed text-muted">
                Members verify a school email by code. Revoking clears the verification and re-blocks transfers and withdrawals. Every revoke is written to the audit log.
            </p>
        </div>

        <span class="chip chip-info">{{ number_format($this->verifiedCount) }} verified</span>
    </div>

    <div class="mt-6">
        <label for="verification-search" class="sr-only">Search verifications</label>

        <input
            id="verification-search"
            type="search"
            wire:model.live.debounce.300ms="search"
            class="field max-w-md"
            placeholder="Search username, email or school email"
            autocomplete="off"
        >
    </div>

    <div class="mt-4">
        @php($verifications = $this->verifications)

        @if ($verifications->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="m12 3.5 9 4.5-9 4.5-9-4.5 9-4.5Z" />
                        <path d="M7 10.5V16c0 1.4 2.2 2.5 5 2.5s5-1.1 5-2.5v-5.5" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">
                    {{ trim($search) === '' ? 'No school verifications yet' : 'No matches' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' ? 'When a member verifies a school email it will appear here.' : 'Try a different username, email or school email.' }}
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-[14px]">
                        <thead class="bg-surface text-[12px] font-semibold uppercase tracking-widest text-muted">
                            <tr>
                                <th scope="col" class="px-5 py-3">Member</th>
                                <th scope="col" class="px-5 py-3">School</th>
                                <th scope="col" class="px-5 py-3">Verified email</th>
                                <th scope="col" class="px-5 py-3">Verified</th>
                                <th scope="col" class="px-5 py-3"><span class="sr-only">Actions</span></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($verifications as $member)
                                <tr>
                                    <td class="px-5 py-4">
                                        <div class="flex items-center gap-3">
                                            <x-user-avatar :user="$member" :size="36" />

                                            <div class="min-w-0">
                                                <p class="truncate font-semibold text-ink">&#64;{{ $member->username }}</p>
                                                <p class="truncate text-[12px] text-muted">{{ $member->email }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-5 py-4 text-muted">{{ $member->profile?->school?->name ?? '—' }}</td>
                                    <td class="px-5 py-4">
                                        <p class="break-all font-medium text-ink">{{ $member->school_email }}</p>
                                    </td>
                                    <td class="px-5 py-4 text-muted">{{ $member->school_verified_at?->format('j M Y, g:ia') }}</td>
                                    <td class="px-5 py-4 text-right">
                                        <button
                                            type="button"
                                            class="text-[13px] font-semibold text-danger"
                                            wire:click="revoke({{ $member->id }})"
                                            wire:confirm="Revoke the school verification for {{ '@'.$member->username }}? They will not be able to transfer or withdraw until they verify again."
                                        >
                                            Revoke
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $verifications->links() }}
            </div>
        @endif
    </div>
</div>
