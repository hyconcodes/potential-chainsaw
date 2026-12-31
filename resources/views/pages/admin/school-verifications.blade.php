<?php

use App\Livewire\AdminComponent;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CampusVerificationService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('Campus verifications')] class extends AdminComponent
{
    public string $search = '';

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function verifications(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return User::query()
            ->whereNotNull('campus_verified_at')
            ->when($search !== '', function ($query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function ($query) use ($term): void {
                    $query->where('username', 'like', $term)
                        ->orWhere('email', 'like', $term)
                        ->orWhere('campus_email_domain', 'like', $term)
                        ->orWhere('campus_institution', 'like', $term);
                });
            })
            ->with(['profile.school'])
            ->latest('campus_verified_at')
            ->paginate(20);
    }

    #[Computed]
    public function verifiedCount(): int
    {
        return User::query()->whereNotNull('campus_verified_at')->count();
    }

    public function revoke(int $userId, CampusVerificationService $campus, AuditLogger $audit): void
    {
        $user = User::query()->findOrFail($userId);

        $campus->revoke($user, $audit);

        unset($this->verifications, $this->verifiedCount);

        $this->dispatch('toast', message: 'Campus verification revoked for @'.$user->username.'.');
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Campus verifications</h1>
            <p class="mt-1 max-w-2xl text-[15px] leading-relaxed text-muted">
                Members who verified an institutional email. Only the institution and domain are stored. Revoking is written to the audit log.
            </p>
        </div>

        <span class="chip chip-info">{{ number_format($this->verifiedCount) }} verified</span>
    </div>

    <div class="mt-6">
        <label for="verification-search" class="sr-only">Search campus verifications</label>

        <input
            id="verification-search"
            type="search"
            wire:model.live.debounce.300ms="search"
            class="field max-w-md"
            placeholder="Search username, account email, institution or domain"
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
                    {{ trim($search) === '' ? 'No campus verifications yet' : 'No matches' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' ? 'When a member verifies a campus email it will appear here.' : 'Try a different username, institution or domain.' }}
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[54rem]">
                        <thead>
                            <tr>
                                <th>Member</th>
                                <th>Institution</th>
                                <th>Domain</th>
                                <th>Verified</th>
                                <th class="text-right">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($verifications as $member)
                                <tr>
                                    <td>
                                        <div class="flex items-center gap-3">
                                            <x-user-avatar :user="$member" :size="36" />

                                            <div class="min-w-0">
                                                <p class="truncate font-semibold text-ink">&#64;{{ $member->username }}</p>
                                                <p class="truncate text-[12px] text-muted">{{ $member->email }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="max-w-[20rem] text-[14px] text-ink">{{ $member->campus_institution ?? '—' }}</td>
                                    <td class="whitespace-nowrap text-[14px] font-medium text-ink">{{ $member->campus_email_domain ?? '—' }}</td>
                                    <td class="whitespace-nowrap text-[13px] text-muted">{{ $member->campus_verified_at?->format('j M Y, g:ia') }}</td>
                                    <td class="text-right">
                                        <button
                                            type="button"
                                            class="text-[13px] font-semibold text-danger"
                                            wire:click="revoke({{ $member->id }})"
                                            wire:confirm="Revoke campus verification for {{ '@'.$member->username }}?"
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
