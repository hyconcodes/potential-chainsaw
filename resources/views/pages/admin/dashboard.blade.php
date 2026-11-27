<?php

use App\Enums\UserRole;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts::admin')] #[Title('Admin')] class extends Component
{
    public int $userCount = 0;

    public int $adminCount = 0;

    public function mount(): void
    {
        $this->userCount = User::query()->count();
        $this->adminCount = User::query()->where('role', UserRole::Admin)->count();
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Dashboard</h1>
            <p class="mt-1 text-[15px] text-muted">A first look at the admin area. Settings and moderation come next.</p>
        </div>

        <span class="chip chip-info">Foundation build</span>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <div class="card p-5">
            <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Accounts</p>
            <p class="mt-2 text-[32px] font-bold leading-none text-ink">{{ number_format($userCount) }}</p>
            <p class="mt-2 text-[13px] text-muted">Registered users</p>
        </div>

        <div class="card p-5">
            <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Administrators</p>
            <p class="mt-2 text-[32px] font-bold leading-none text-ink">{{ number_format($adminCount) }}</p>
            <p class="mt-2 text-[13px] text-muted">With access to this area</p>
        </div>

        <div class="card p-5">
            <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Signed in as</p>
            <p class="mt-2 truncate text-[18px] font-semibold text-ink">{{ auth()->user()->name }}</p>
            <p class="mt-2 text-[13px] text-muted">Administrator</p>
        </div>
    </div>
</div>
