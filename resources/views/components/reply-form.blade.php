@props(['targetId', 'anonymous' => false])

<form wire:submit="addReply" class="mt-3 rounded-tile bg-surface p-3">
    <label for="reply-body-{{ $targetId }}" class="sr-only">Write a reply</label>

    <textarea
        id="reply-body-{{ $targetId }}"
        wire:model="replyBody"
        rows="2"
        class="field field-area min-h-20 bg-white"
        placeholder="Write a reply&hellip;"
    ></textarea>

    @error('replyBody')
        <p class="mt-1 text-[13px] font-medium text-danger">{{ $message }}</p>
    @enderror

    <div class="mt-2 flex flex-wrap items-center justify-between gap-2">
        <x-anonymous-toggle :on="$anonymous" property="replyAnonymous" />

        <div class="flex items-center gap-2">
            <button type="button" wire:click="cancelReply" class="h-10 rounded-pill px-3 text-[13px] font-semibold text-muted">
                Cancel
            </button>

            <button
                type="submit"
                class="inline-flex h-10 items-center rounded-pill bg-accent px-5 text-[13px] font-semibold text-accent-ink transition active:scale-95"
                wire:loading.attr="disabled"
                wire:target="addReply"
            >
                <span wire:loading.remove wire:target="addReply">Reply</span>
                <span wire:loading wire:target="addReply">Sending&hellip;</span>
            </button>
        </div>
    </div>
</form>
