<?php

use App\Livewire\AdminComponent;
use App\Models\Comment;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Reports')] class extends AdminComponent
{
    use WithPagination;

    public string $status = 'open';

    public string $type = '';

    public string $search = '';

    /** @var array<int, string> Report id to revealed author username. View-only for this page. */
    public array $revealed = [];

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, Report>
     */
    #[Computed]
    public function reports(): LengthAwarePaginator
    {
        $search = trim($this->search);

        return Report::query()
            ->with(['reporter', 'resolvedBy'])
            ->when($this->status !== '', fn ($query) => $query->where('status', $this->status))
            ->when($this->type !== '', fn ($query) => $query->where('reportable_type', $this->type))
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('reporter', fn ($reporter) => $reporter
                    ->where('username', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%'));
            })
            ->latest('id')
            ->paginate(20);
    }

    #[Computed]
    public function openCount(): int
    {
        return Report::query()->where('status', 'open')->count();
    }

    /**
     * A safe preview of each report. Anonymous authors are never resolved into
     * the row until an admin reveals them on this page.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function rows(): array
    {
        $admin = auth()->user();
        $moderation = app(ModerationService::class);

        return $this->reports->getCollection()->map(function (Report $report) use ($admin, $moderation): array {
            $target = $moderation->target($report);
            $author = $moderation->targetAuthor($report);
            $anonymous = $moderation->isAnonymous($report);
            $deleted = $target === null || (method_exists($target, 'trashed') && $target->trashed());
            $revealed = $anonymous && isset($this->revealed[$report->getKey()]);

            $snippet = match (true) {
                $target instanceof Post => Str::limit(trim($target->body) !== '' ? $target->body : 'Media post', 140),
                $target instanceof Comment => Str::limit($target->body, 140),
                $target instanceof Message => Str::limit($target->body, 140),
                $target instanceof User => '@'.$target->username,
                default => 'Content is no longer available.',
            };

            return [
                'id' => $report->getKey(),
                'reason' => $report->reason->label(),
                'details' => $report->details,
                'status' => $report->status,
                'created_at' => $report->created_at,
                'reporter' => $report->reporter?->username ?? 'Deleted member',
                'type' => class_basename($report->reportable_type),
                'snippet' => $snippet,
                'deleted' => $deleted,
                'anonymous' => $anonymous,
                'revealed' => $revealed,
                'author' => $author === null ? null : [
                    'label' => $anonymous && ! $revealed
                        ? ($target?->anon_name ?? 'Anonymous')
                        : '@'.$author->username,
                    'status' => $author->isBanned()
                        ? 'Banned'
                        : ($author->isSuspended() ? 'Suspended' : ($author->warned_at !== null ? 'Warned' : 'Active')),
                    'can_act' => ! $author->is($admin) && ! $author->isAdmin(),
                ],
                'can_delete' => ! $deleted && ! $target instanceof User,
                'media' => $target instanceof Post
                    ? $target->media->take(4)->map(fn ($media): array => [
                        'url' => route('media.show', $media),
                        'type' => $media->type->value,
                    ])->all()
                    : [],
            ];
        })->all();
    }

    public function dismiss(int $reportId): void
    {
        $this->act($reportId, 'Report dismissed.', function (Report $report, User $admin): void {
            app(ModerationService::class)->dismiss($report, $admin);
        });
    }

    public function warn(int $reportId): void
    {
        $this->act($reportId, 'Author warned.', function (Report $report, User $admin): void {
            app(ModerationService::class)->warn($report, $admin);
        });
    }

    public function deleteContent(int $reportId): void
    {
        $this->act($reportId, 'Content deleted.', function (Report $report, User $admin): void {
            app(ModerationService::class)->deleteContent($report, $admin);
        });
    }

    public function suspend(int $reportId): void
    {
        $this->act($reportId, 'Account suspended.', function (Report $report, User $admin): void {
            $author = app(ModerationService::class)->targetAuthor($report);

            if ($author === null) {
                throw new \InvalidArgumentException('This item has no author to act on.');
            }

            app(ModerationService::class)->suspend($author, $admin, $report);
        });
    }

    public function ban(int $reportId): void
    {
        $this->act($reportId, 'Account banned.', function (Report $report, User $admin): void {
            $author = app(ModerationService::class)->targetAuthor($report);

            if ($author === null) {
                throw new \InvalidArgumentException('This item has no author to act on.');
            }

            app(ModerationService::class)->ban($author, $admin, $report);
        });
    }

    public function reveal(int $reportId): void
    {
        $this->act($reportId, 'Author revealed.', function (Report $report, User $admin): void {
            $author = app(ModerationService::class)->revealAuthor($report, $admin);

            $this->revealed[$report->getKey()] = $author->username;
        });
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function types(): array
    {
        return [
            ['value' => User::class, 'label' => 'Profile'],
            ['value' => Post::class, 'label' => 'Post'],
            ['value' => Comment::class, 'label' => 'Comment or reply'],
            ['value' => Message::class, 'label' => 'Message'],
        ];
    }

    private function act(int $reportId, string $success, callable $action): void
    {
        $report = Report::query()->findOrFail($reportId);
        $admin = auth()->user();

        try {
            $action($report, $admin);
        } catch (AuthorizationException) {
            $this->dispatch('toast', message: 'You cannot do that to this account.');

            return;
        } catch (\InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        unset($this->reports, $this->rows, $this->openCount);

        $this->dispatch('toast', message: $success);
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Reports</h1>
            <p class="mt-1 max-w-2xl text-[15px] leading-relaxed text-muted">
                Review flagged profiles, posts, comments and messages. Anonymous authors are only shown when you reveal them from a report, and every reveal is recorded in the audit log.
            </p>
        </div>

        <span class="chip chip-info">{{ number_format($this->openCount) }} open</span>
    </div>

    <div class="mt-6 flex flex-wrap gap-3">
        <div class="min-w-0 flex-1">
            <label for="report-search" class="sr-only">Search reporters</label>

            <input
                id="report-search"
                type="search"
                wire:model.live.debounce.300ms="search"
                class="field"
                placeholder="Search reporter username or email"
                autocomplete="off"
            >
        </div>

        <div>
            <label for="report-type" class="sr-only">Type</label>

            <select id="report-type" wire:model.live="type" class="field w-48">
                <option value="">All types</option>

                @foreach ($this->types() as $option)
                    <option value="{{ $option['value'] }}">{{ $option['label'] }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="report-status" class="sr-only">Status</label>

            <select id="report-status" wire:model.live="status" class="field w-44">
                <option value="">All statuses</option>
                <option value="open">Open</option>
                <option value="reviewed">Reviewed</option>
                <option value="dismissed">Dismissed</option>
            </select>
        </div>
    </div>

    <div class="mt-4">
        @if ($this->rows === [])
            <div class="card flex flex-col items-center px-6 py-14 text-center">
                <div class="grid size-20 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                    <svg class="size-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3 4 6v6c0 4.4 3.4 8.5 8 9 4.6-.5 8-4.6 8-9V6l-8-3Z" />
                        <path d="m9 12 2 2 4-4" />
                    </svg>
                </div>

                <h2 class="mt-5 text-[20px] font-bold tracking-tight text-ink">
                    {{ trim($search) === '' && $type === '' && $status === 'open' ? 'The queue is clear' : 'No matching reports' }}
                </h2>
                <p class="mt-2 max-w-sm text-[14px] leading-relaxed text-muted">
                    {{ trim($search) === '' && $type === '' && $status === 'open' ? 'New reports will appear here as members flag content.' : 'Try another status, type or search.' }}
                </p>
            </div>
        @else
            <div class="space-y-4">
                @foreach ($this->rows as $row)
                    <article wire:key="report-{{ $row['id'] }}" class="card p-5">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="chip">{{ $row['type'] }}</span>
                                    <span @class([
                                        'chip',
                                        'chip-info' => $row['status']->value === 'open',
                                        'bg-success/10 text-success' => $row['status']->value === 'reviewed',
                                    ])>{{ $row['status']->label() }}</span>

                                    @if ($row['anonymous'])
                                        <span class="chip">Anonymous</span>
                                    @endif

                                    @if ($row['deleted'])
                                        <span class="chip bg-danger/10 text-danger">Deleted</span>
                                    @endif
                                </div>

                                <p class="mt-2 text-[15px] font-semibold text-ink">{{ $row['reason'] }}</p>
                                <p class="mt-1 max-w-2xl whitespace-pre-line break-words text-[14px] leading-relaxed text-ink">{{ $row['snippet'] }}</p>

                                @if ($row['details'])
                                    <p class="mt-2 max-w-2xl rounded-thumb bg-surface px-3 py-2 text-[13px] leading-relaxed text-muted">
                                        {{ $row['details'] }}
                                    </p>
                                @endif

                                @if ($row['media'] !== [])
                                    <div class="mt-3 flex flex-wrap gap-2">
                                        @foreach ($row['media'] as $media)
                                            <a href="{{ $media['url'] }}" target="_blank" rel="noreferrer" class="block">
                                                @if ($media['type'] === 'video')
                                                    <span class="grid size-16 place-items-center rounded-thumb bg-surface text-[11px] font-semibold text-muted">Video</span>
                                                @else
                                                    <img src="{{ $media['url'] }}" alt="Reported media" class="size-16 rounded-thumb object-cover">
                                                @endif
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>

                            <div class="text-right text-[12px] leading-relaxed text-muted">
                                <p>Reported by <span class="font-semibold text-ink">&#64;{{ $row['reporter'] }}</span></p>
                                <p>{{ $row['created_at']?->format('j M Y, g:ia') }}</p>

                                @if ($row['author'] !== null)
                                    <p class="mt-2">
                                        Author:
                                        <span class="font-semibold text-ink">{{ $row['author']['label'] }}</span>
                                    </p>
                                    <p>{{ $row['author']['status'] }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-2 border-t border-line pt-4">
                            @if ($row['status']->value === 'open')
                                <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[13px]" wire:click="dismiss({{ $row['id'] }})">
                                    Dismiss
                                </button>
                            @endif

                            @if ($row['author'] !== null && $row['author']['can_act'])
                                <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[13px]" wire:click="warn({{ $row['id'] }})">
                                    Warn author
                                </button>
                            @endif

                            @if ($row['can_delete'])
                                <button
                                    type="button"
                                    class="btn btn-secondary h-10 w-auto px-4 text-[13px] text-danger"
                                    wire:click="deleteContent({{ $row['id'] }})"
                                    wire:confirm="Delete this content? This cannot be undone."
                                >
                                    Delete content
                                </button>
                            @endif

                            @if ($row['author'] !== null && $row['author']['can_act'])
                                <button
                                    type="button"
                                    class="btn btn-secondary h-10 w-auto px-4 text-[13px] text-danger"
                                    wire:click="suspend({{ $row['id'] }})"
                                    wire:confirm="Suspend this account? They will be logged out and cannot log in until reinstated."
                                >
                                    Suspend
                                </button>

                                <button
                                    type="button"
                                    class="btn btn-secondary h-10 w-auto px-4 text-[13px] text-danger"
                                    wire:click="ban({{ $row['id'] }})"
                                    wire:confirm="Ban this account? They will be logged out and cannot log in until reinstated."
                                >
                                    Ban
                                </button>
                            @endif

                            @if ($row['anonymous'] && ! $row['revealed'])
                                <button
                                    type="button"
                                    class="btn btn-secondary h-10 w-auto px-4 text-[13px]"
                                    wire:click="reveal({{ $row['id'] }})"
                                    wire:confirm="Reveal the real author of this anonymous content? This is recorded in the audit log."
                                >
                                    Reveal author
                                </button>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-4">
                {{ $this->reports->links() }}
            </div>
        @endif
    </div>
</div>
