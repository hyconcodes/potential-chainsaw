<?php

use App\Enums\UserRole;
use App\Livewire\AdminComponent;
use App\Models\AuditLog;
use App\Models\Avatar;
use App\Models\Plan;
use App\Models\Report;
use App\Models\User;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

new #[Layout('layouts::admin')] #[Title('Admin')] class extends AdminComponent
{
    public int $userCount = 0;

    public int $adminCount = 0;

    public int $planCount = 0;

    public int $activePlanCount = 0;

    public int $avatarCount = 0;

    public int $auditCount = 0;

    public int $openReportCount = 0;

    public int $suspendedCount = 0;

    public int $bannedCount = 0;

    public function mount(): void
    {
        $this->userCount = User::query()->count();
        $this->adminCount = User::query()->where('role', UserRole::Admin)->count();
        $this->planCount = Plan::query()->count();
        $this->activePlanCount = Plan::query()->where('is_active', true)->count();
        $this->avatarCount = Avatar::query()->where('is_active', true)->count();
        $this->auditCount = AuditLog::query()->count();
        $this->openReportCount = Report::query()->where('status', 'open')->count();
        $this->suspendedCount = User::query()->whereNotNull('suspended_at')->count();
        $this->bannedCount = User::query()->whereNotNull('banned_at')->count();
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Dashboard</h1>
            <p class="mt-1 text-[15px] text-muted">Reports, accounts, coin plans, security and payouts at a glance.</p>
        </div>

        <span class="chip chip-info">Phase 8</span>
    </div>

    <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="card p-5">
            <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Accounts</p>
            <p class="mt-2 text-[32px] font-bold leading-none text-ink">{{ number_format($userCount) }}</p>
            <p class="mt-2 text-[13px] text-muted">{{ number_format($adminCount) }} administrators</p>
        </div>

        <a href="{{ route('admin.reports') }}" class="card p-5 transition hover:shadow-lift" wire:navigate>
            <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Open reports</p>
            <p class="mt-2 text-[32px] font-bold leading-none text-ink">{{ number_format($openReportCount) }}</p>
            <p class="mt-2 text-[13px] text-muted">Waiting for a decision</p>
        </a>

        <a href="{{ route('admin.users') }}" class="card p-5 transition hover:shadow-lift" wire:navigate>
            <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Restricted accounts</p>
            <p class="mt-2 text-[32px] font-bold leading-none text-ink">{{ number_format($suspendedCount + $bannedCount) }}</p>
            <p class="mt-2 text-[13px] text-muted">{{ number_format($suspendedCount) }} suspended &middot; {{ number_format($bannedCount) }} banned</p>
        </a>

        <div class="card p-5">
            <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Audit entries</p>
            <p class="mt-2 text-[32px] font-bold leading-none text-ink">{{ number_format($auditCount) }}</p>
            <p class="mt-2 text-[13px] text-muted">Every admin action, recorded</p>
        </div>
    </div>

    <h2 class="mt-8 text-[13px] font-semibold uppercase tracking-widest text-muted">Manage</h2>

    <div class="mt-3 grid gap-4 sm:grid-cols-2">
        <a href="{{ route('admin.reports') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">Reports</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">Review flagged content and act on accounts.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>

        <a href="{{ route('admin.users') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">Users</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">Search accounts, change usernames and reinstate members.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>

        <a href="{{ route('admin.settings') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">Settings</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">Prices, fees, limits and feature flags.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>

        <a href="{{ route('admin.plans') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">Plans</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">Coin bundles, prices and the one-time Starter rule.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>

        <a href="{{ route('admin.avatars') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">Avatars</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">Fallback avatars used when a member has no profile photo.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>

        <a href="{{ route('admin.school-verifications') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">School verifications</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">Review verified school emails and revoke them.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>

        <a href="{{ route('admin.withdrawals') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">Withdrawals</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">Toggle payouts, watch the queue and retry failures.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>

        <a href="{{ route('admin.audit-log') }}" class="card flex items-start justify-between gap-4 p-5 transition hover:shadow-lift" wire:navigate>
            <div>
                <p class="text-[18px] font-semibold text-ink">Audit log</p>
                <p class="mt-1 text-[14px] leading-relaxed text-muted">A read-only record of what admins changed.</p>
            </div>
            <span class="icon-btn" aria-hidden="true">
                <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m9 6 6 6-6 6" />
                </svg>
            </span>
        </a>
    </div>
</div>
