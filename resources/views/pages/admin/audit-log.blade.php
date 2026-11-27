<?php

use App\Livewire\AdminComponent;
use App\Models\AuditLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Audit log')] class extends AdminComponent
{
    use WithPagination;

    public string $action = '';

    public function updatedAction(): void
    {
        $this->resetPage();
    }

    public function render()
    {
        $logs = AuditLog::query()
            ->with('user')
            ->when($this->action !== '', fn ($query) => $query->where('action', $this->action))
            ->latest('id')
            ->paginate(20);

        return $this->view([
            'logs' => $logs,
            'actions' => AuditLog::query()->distinct()->orderBy('action')->pluck('action'),
        ]);
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Audit log</h1>
            <p class="mt-1 max-w-xl text-[15px] leading-relaxed text-muted">
                A read-only record of administrative actions. Rows are never edited or deleted.
            </p>
        </div>

        <div class="w-full sm:w-64">
            <label for="audit-action" class="sr-only">Filter by action</label>
            <select id="audit-action" wire:model.live="action" class="field h-11">
                <option value="">All actions</option>
                @foreach ($actions as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <div class="mt-6">
        @if ($logs->isEmpty())
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M8 6h12M8 12h12M8 18h12" />
                        <circle cx="4" cy="6" r="1" fill="currentColor" stroke="none" />
                        <circle cx="4" cy="12" r="1" fill="currentColor" stroke="none" />
                        <circle cx="4" cy="18" r="1" fill="currentColor" stroke="none" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">Nothing recorded yet</h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    Actions like saving settings or adding a plan will appear here.
                </p>
            </div>
        @else
            <div class="card overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[52rem]">
                        <thead>
                            <tr>
                                <th>When</th>
                                <th>Admin</th>
                                <th>Action</th>
                                <th>Subject</th>
                                <th>Details</th>
                                <th>IP</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($logs as $log)
                                <tr class="align-top">
                                    <td class="whitespace-nowrap text-[13px] text-muted">
                                        {{ $log->created_at?->format('M j, Y H:i') ?? '—' }}
                                    </td>
                                    <td>
                                        <p class="text-[13px] font-semibold text-ink">{{ $log->user?->name ?? 'System' }}</p>
                                        <p class="text-[12px] text-muted">{{ $log->user?->email ?? 'No actor' }}</p>
                                    </td>
                                    <td>
                                        <span class="inline-flex h-7 items-center rounded-pill bg-brand-soft px-2.5 text-[11px] font-semibold text-brand-soft-ink">
                                            {{ $log->action }}
                                        </span>
                                    </td>
                                    <td class="text-[13px] text-muted">
                                        {{ $log->subject_type ? class_basename($log->subject_type).' #'.$log->subject_id : '—' }}
                                    </td>
                                    <td>
                                        @if ($log->meta)
                                            <details>
                                                <summary class="cursor-pointer text-[13px] font-semibold text-brand-soft-ink">View</summary>
                                                <pre class="mt-2 max-w-xs overflow-x-auto rounded-thumb bg-surface p-2 text-[11px] leading-relaxed text-ink">{{ json_encode($log->meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
                                            </details>
                                        @else
                                            <span class="text-[13px] text-muted">—</span>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-[13px] text-muted">{{ $log->ip_address ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="mt-4">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</div>
