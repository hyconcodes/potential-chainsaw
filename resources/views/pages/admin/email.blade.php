<?php

use App\Livewire\AdminComponent;
use App\Mail\AdminBroadcastMail;
use App\Models\School;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\WithPagination;

new #[Layout('layouts::admin')] #[Title('Compose email')] class extends AdminComponent
{
    use WithPagination;

    public string $subject = '';

    public string $body = '';

    public string $search = '';

    public string $schoolId = '';

    /**
     * @var array<int, int|string>
     */
    public array $selected = [];

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedSchoolId(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function recipients(): LengthAwarePaginator
    {
        return $this->recipientQuery()
            ->with(['profile.school'])
            ->orderBy('id')
            ->paginate(25);
    }

    /**
     * @return \Illuminate\Support\Collection<int, School>
     */
    #[Computed]
    public function schools(): \Illuminate\Support\Collection
    {
        return School::query()->orderBy('name')->get(['id', 'name']);
    }

    #[Computed]
    public function selectedCount(): int
    {
        return count($this->selected);
    }

    public function selectAllMatching(): void
    {
        $ids = $this->recipientQuery()->orderBy('id')->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $this->selected = array_values(array_unique([
            ...array_map('intval', $this->selected),
            ...$ids,
        ]));
    }

    public function deselectAll(): void
    {
        $this->selected = [];
    }

    public function send(AuditLogger $audit): void
    {
        $validated = $this->validate([
            'subject' => ['required', 'string', 'min:3', 'max:150'],
            'body' => ['required', 'string', 'min:3', 'max:10000'],
            'selected' => ['required', 'array', 'min:1'],
            'selected.*' => ['integer', 'exists:users,id'],
        ], [
            'subject.required' => 'Add a subject.',
            'body.required' => 'Write the email body.',
            'selected.required' => 'Select at least one recipient.',
            'selected.min' => 'Select at least one recipient.',
        ]);

        $recipients = User::query()
            ->whereIn('id', array_map('intval', $validated['selected']))
            ->get(['id', 'email']);

        $queued = 0;

        foreach ($recipients as $recipient) {
            if (! filter_var($recipient->email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            Mail::to($recipient->email)->queue(new AdminBroadcastMail($validated['subject'], $validated['body']));
            $queued++;
        }

        $audit->record('admin.email.queued', meta: [
            'subject' => $validated['subject'],
            'recipients' => $queued,
            'school_id' => $this->schoolId !== '' ? (int) $this->schoolId : null,
        ]);

        $this->reset('subject', 'body', 'selected');

        $this->dispatch('toast', message: 'Email queued for '.number_format($queued).' recipient'.($queued === 1 ? '' : 's').'.');
    }

    /**
     * @return Builder<User>
     */
    private function recipientQuery(): Builder
    {
        $search = trim($this->search);

        return User::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $term = '%'.$search.'%';

                $query->where(function (Builder $query) use ($term): void {
                    $query->where('username', 'like', $term)
                        ->orWhere('email', 'like', $term);
                });
            })
            ->when($this->schoolId !== '', fn (Builder $query) => $query->whereHas(
                'profile',
                fn (Builder $query) => $query->where('school_id', (int) $this->schoolId),
            ));
    }
};
?>

<div>
    <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[24px] font-bold leading-tight tracking-tight text-ink">Compose email</h1>
            <p class="mt-1 max-w-2xl text-[15px] leading-relaxed text-muted">
                Send a title and body to selected members. Filter by school, select all matching, or tick individual recipients. Replies go to {{ config('mail.reply_to.address') }}.
            </p>
        </div>

        <span class="chip chip-info">{{ number_format($this->selectedCount) }} selected</span>
    </div>

    <div class="mt-6 grid gap-4 xl:grid-cols-[minmax(0,1fr)_32rem]">
        <section class="card overflow-hidden">
            <div class="border-b border-line p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h2 class="text-[17px] font-semibold text-ink">Recipients</h2>
                        <p class="mt-1 text-[13px] text-muted">Select all matching or tick people below.</p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button type="button" class="chip" wire:click="selectAllMatching">Select all matching</button>
                        <button type="button" class="chip" wire:click="deselectAll">Deselect all</button>
                    </div>
                </div>

                <div class="mt-4 flex flex-wrap gap-3">
                    <div class="min-w-0 flex-1">
                        <label for="email-search" class="sr-only">Search recipients</label>
                        <input id="email-search" type="search" wire:model.live.debounce.300ms="search" class="field" placeholder="Search username or email" autocomplete="off">
                    </div>

                    <div>
                        <label for="email-school" class="sr-only">School</label>
                        <select id="email-school" wire:model.live="schoolId" class="field w-56">
                            <option value="">All schools</option>
                            @foreach ($this->schools as $school)
                                <option value="{{ $school->getKey() }}">{{ $school->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </div>

            @php($recipients = $this->recipients)

            @if ($recipients->isEmpty())
                <div class="px-6 py-12 text-center text-[14px] text-muted">No members match these filters.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="admin-table min-w-[42rem]">
                        <thead>
                            <tr>
                                <th class="w-12"></th>
                                <th>Member</th>
                                <th>School</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recipients as $member)
                                <tr wire:key="email-recipient-{{ $member->getKey() }}">
                                    <td>
                                        <input
                                            type="checkbox"
                                            value="{{ $member->getKey() }}"
                                            wire:model.live="selected"
                                            class="size-4 rounded border-line text-accent focus:ring-accent"
                                            aria-label="Select {{ '@'.$member->username }}"
                                        >
                                    </td>
                                    <td>
                                        <p class="font-semibold text-ink">&#64;{{ $member->username }}</p>
                                        <p class="text-[12px] text-muted">{{ $member->email }}</p>
                                    </td>
                                    <td class="text-[13px] text-muted">{{ $member->profile?->school?->name ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-line p-4">
                    {{ $recipients->links() }}
                </div>
            @endif
        </section>

        <form wire:submit="send" class="card h-fit p-5">
            <h2 class="text-[17px] font-semibold text-ink">Message</h2>

            <div class="mt-4 space-y-4">
                <div>
                    <label for="email-subject" class="mb-1.5 block text-[13px] font-semibold text-ink">Subject</label>
                    <input id="email-subject" type="text" wire:model="subject" maxlength="150" class="field @error('subject') border-danger @enderror" placeholder="A clear subject">
                    @error('subject') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="email-body" class="mb-1.5 block text-[13px] font-semibold text-ink">Body</label>
                    <textarea id="email-body" wire:model="body" rows="12" maxlength="10000" class="field field-area @error('body') border-danger @enderror" placeholder="Write your message…"></textarea>
                    @error('body') <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p> @enderror
                </div>

                @error('selected')
                    <p class="rounded-tile bg-danger/5 p-3 text-[13px] font-medium text-danger" role="alert">{{ $message }}</p>
                @enderror

                <p class="text-[12px] leading-relaxed text-muted">
                    Emails are queued. Replies go to {{ config('mail.reply_to.address') }}.
                </p>

                <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="send">
                    <span wire:loading.remove wire:target="send">Send to {{ number_format($this->selectedCount) }} recipient{{ $this->selectedCount === 1 ? '' : 's' }}</span>
                    <span wire:loading wire:target="send">Queueing&hellip;</span>
                </x-ui.button>
            </div>
        </form>
    </div>
</div>
