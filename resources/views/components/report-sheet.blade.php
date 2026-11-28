@props(['name' => 'report'])

<x-sheet :name="$name" title="Report">
    <p class="mt-2 text-[14px] leading-relaxed text-muted">
        Tell us what is wrong. Reports are private and reviewed by the team.
    </p>

    <form wire:submit="submitReport" class="mt-4 space-y-3">
        <div class="space-y-2" role="radiogroup" aria-label="Reason">
            @foreach (\App\Enums\ReportReason::options() as $reason)
                <label class="flex cursor-pointer items-center gap-3 rounded-card bg-surface px-4 py-3 text-[14px]">
                    <input
                        type="radio"
                        wire:model="reportReason"
                        value="{{ $reason['value'] }}"
                        class="size-4 border-line text-accent focus:ring-accent"
                    >
                    <span class="font-medium text-ink">{{ $reason['label'] }}</span>
                </label>
            @endforeach
        </div>

        @error('reportReason') <p class="text-[13px] font-medium text-danger">{{ $message }}</p> @enderror

        <textarea
            wire:model="reportDetails"
            rows="3"
            maxlength="500"
            class="field field-area"
            placeholder="Anything else we should know? (optional)"
        ></textarea>

        @error('reportDetails') <p class="text-[13px] font-medium text-danger">{{ $message }}</p> @enderror

        <x-ui.button type="submit" wire:loading.attr="disabled" wire:target="submitReport">
            <span wire:loading.remove wire:target="submitReport">Send report</span>
            <span wire:loading wire:target="submitReport">Sending&hellip;</span>
        </x-ui.button>
    </form>
</x-sheet>
