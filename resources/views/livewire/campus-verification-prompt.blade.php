<div>
    @if ($show)
        <div
            x-data="{ open: true }"
            x-show="open"
            x-cloak
            x-on:keydown.escape.window="$wire.dismiss()"
            class="fixed inset-0 z-50"
            role="dialog"
            aria-modal="true"
            aria-labelledby="campus-verification-title"
        >
            <div class="absolute inset-0 bg-ink/40" wire:click="dismiss"></div>

            <div
                x-show="open"
                x-transition:enter="motion-safe:transition motion-safe:duration-300"
                x-transition:enter-start="translate-y-6 opacity-0"
                x-transition:enter-end="translate-y-0 opacity-100"
                class="sheet absolute inset-x-0 bottom-0 z-10"
            >
                <div class="sheet-handle"></div>

                <div class="flex items-start gap-4">
                    <span class="grid size-12 shrink-0 place-items-center rounded-pill bg-brand-soft text-brand-soft-ink" aria-hidden="true">
                        <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 3.5 5 7v5c0 4 3 6.5 7 8 4-1.5 7-4 7-8V7l-7-3.5Z" />
                            <path d="m9 12 2 2 4-4" />
                        </svg>
                    </span>

                    <div class="min-w-0">
                        <h2 id="campus-verification-title" class="text-[22px] font-bold tracking-tight text-ink">Verify your campus email</h2>
                        <p class="mt-1 text-[14px] leading-relaxed text-muted">
                            Get a campus badge. We only use this to confirm your institution. We never contact your school or share your data with them.
                        </p>
                    </div>
                </div>

                @if ($error !== '')
                    <p class="mt-4 rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $error }}</p>
                @endif

                @if ($step === 'email')
                    <form wire:submit="sendCode" class="mt-5 space-y-3">
                        <x-ui.field
                            name="email"
                            label="Campus email"
                            type="email"
                            wire:model="email"
                            placeholder="you@bouesti.edu.ng"
                            autocomplete="email"
                            autocapitalize="none"
                            required
                        />

                        <p class="text-[12px] leading-relaxed text-muted">
                            Only approved .edu.ng institutional domains are accepted.
                        </p>

                        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="sendCode">
                            <span wire:loading.remove wire:target="sendCode">Send code</span>
                            <span wire:loading wire:target="sendCode">Sending&hellip;</span>
                        </x-ui.button>

                        <button type="button" class="btn btn-secondary" wire:click="dismiss">Not now</button>
                    </form>
                @else
                    <div class="mt-4 rounded-tile bg-surface p-4">
                        <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Institution</p>
                        <p class="mt-1 text-[15px] font-semibold text-ink">{{ $institution }}</p>
                        <p class="mt-1 text-[13px] text-muted">{{ $email }}</p>
                    </div>

                    @if ($message !== '')
                        <p class="mt-3 text-[13px] font-medium text-muted">{{ $message }}</p>
                    @endif

                    <form wire:submit="verify" class="mt-4 space-y-3">
                        <x-ui.field
                            name="code"
                            label="Verification code"
                            inputmode="numeric"
                            maxlength="6"
                            wire:model="code"
                            autocomplete="one-time-code"
                            required
                        />

                        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="verify">
                            <span wire:loading.remove wire:target="verify">Verify campus email</span>
                            <span wire:loading wire:target="verify">Checking&hellip;</span>
                        </x-ui.button>

                        <div class="flex items-center justify-between gap-3">
                            <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[14px]" wire:click="backToEmail">Change email</button>
                            <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[14px]" wire:click="sendCode">Resend code</button>
                        </div>

                        <button type="button" class="w-full py-2 text-[13px] font-semibold text-muted" wire:click="dismiss">Not now</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
