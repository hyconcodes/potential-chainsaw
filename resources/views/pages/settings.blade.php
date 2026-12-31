<?php

use App\Exceptions\InvalidPinException;
use App\Exceptions\PinLockedException;
use App\Models\BankAccount;
use App\Models\User;
use App\Services\BankAccountService;
use App\Services\CampusVerificationService;
use App\Services\Payments\PaymentGateway;
use App\Services\PinService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Settings')] class extends Component
{
    public string $currentPin = '';

    public string $pin = '';

    public string $pinConfirmation = '';

    public string $pinMessage = '';

    public string $pinError = '';

    public string $schoolEmail = '';

    public string $schoolCode = '';

    public string $schoolStep = 'form';

    public string $schoolMessage = '';

    public string $schoolError = '';

    public string $bankCode = '';

    public string $accountNumber = '';

    public string $bankMessage = '';

    public string $bankError = '';

    public bool $incognito = false;

    /**
     * @var array<int, array{name: string, code: string}>
     */
    public array $banks = [];

    public function mount(SettingsService $settings): void
    {
        $user = auth()->user();

        $this->incognito = (bool) $user->profile?->is_incognito;

        if ((bool) $settings->get('withdraw_enabled') && $user->bankAccount()->doesntExist()) {
            $this->loadBanks();
        }
    }

    public function updatedIncognito(bool $value): void
    {
        $profile = auth()->user()->profile;

        if ($profile === null) {
            return;
        }

        $profile->update(['is_incognito' => $value]);

        unset($this->user);

        $this->dispatch(
            'toast',
            message: $value
                ? 'Incognito on. You are hidden from Discover.'
                : 'Incognito off. You are back in Discover.',
        );
    }

    #[Computed]
    public function user(): User
    {
        return auth()->user()->fresh(['profile.school', 'bankAccount']);
    }

    #[Computed]
    public function bankAccount(): ?BankAccount
    {
        return $this->user->bankAccount;
    }

    #[Computed]
    public function campusEnabled(): bool
    {
        return (bool) app(SettingsService::class)->get('campus_verification_enabled');
    }

    #[Computed]
    public function withdrawEnabled(): bool
    {
        return (bool) app(SettingsService::class)->get('withdraw_enabled');
    }

    public function createPin(PinService $pins): void
    {
        $this->pinError = '';
        $this->pinMessage = '';

        if ($this->user->hasPin()) {
            $this->pinError = 'You already have a PIN. Change it below.';

            return;
        }

        $this->validate([
            'pin' => ['required', 'digits:4'],
            'pinConfirmation' => ['required', 'digits:4', 'same:pin'],
        ], [
            'pin.digits' => 'Your PIN must be exactly four digits.',
            'pinConfirmation.same' => 'The two PINs do not match.',
        ]);

        $this->throttlePin();

        $pins->setPin(auth()->user(), $this->pin);

        $this->reset('pin', 'pinConfirmation');
        $this->pinMessage = 'Your PIN is set. Keep it private.';
        unset($this->user);

        $this->dispatch('toast', message: 'PIN created.');
    }

    public function changePin(PinService $pins): void
    {
        $this->pinError = '';
        $this->pinMessage = '';

        $this->validate([
            'currentPin' => ['required', 'digits:4'],
            'pin' => ['required', 'digits:4', 'different:currentPin'],
            'pinConfirmation' => ['required', 'digits:4', 'same:pin'],
        ], [
            'pin.digits' => 'Your new PIN must be exactly four digits.',
            'pin.different' => 'Choose a PIN different from the current one.',
            'pinConfirmation.same' => 'The two new PINs do not match.',
        ]);

        $this->throttlePin();

        try {
            $pins->changePin(auth()->user(), $this->currentPin, $this->pin);
        } catch (InvalidPinException|PinLockedException|\InvalidArgumentException $exception) {
            $this->pinError = $exception->getMessage();

            return;
        }

        $this->reset('currentPin', 'pin', 'pinConfirmation');
        $this->pinMessage = 'Your PIN was changed.';
        unset($this->user);

        $this->dispatch('toast', message: 'PIN changed.');
    }

    public function sendSchoolCode(CampusVerificationService $campus): void
    {
        $this->schoolError = '';
        $this->schoolMessage = '';

        $this->validate([
            'schoolEmail' => ['required', 'email', 'max:255'],
        ], [
            'schoolEmail.email' => 'Enter a valid campus email address.',
        ]);

        try {
            $institution = $campus->institutionFor($this->schoolEmail);
            $wait = $campus->send($this->user, $this->schoolEmail);
        } catch (\InvalidArgumentException $exception) {
            $this->schoolError = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->schoolError = 'We could not send the code. Please try again.';

            return;
        }

        $this->schoolStep = 'verify';
        $this->schoolEmail = mb_strtolower(trim($this->schoolEmail));
        $this->schoolMessage = $institution;

        $this->dispatch(
            'toast',
            message: $wait > 0
                ? 'Wait '.$wait.'s before asking for another code.'
                : 'We sent a 6-digit code to '.$this->schoolEmail.'.',
        );
    }

    public function verifySchool(CampusVerificationService $campus): void
    {
        $this->schoolError = '';
        $this->schoolMessage = '';

        $this->validate([
            'schoolCode' => ['required', 'digits:6'],
        ], [
            'schoolCode.digits' => 'The campus code is six digits.',
        ]);

        try {
            $campus->verify($this->user, $this->schoolEmail, $this->schoolCode);
        } catch (\InvalidArgumentException $exception) {
            $this->schoolError = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->schoolError = 'We could not check that code. Please try again.';

            return;
        }

        $this->reset('schoolCode', 'schoolStep', 'schoolEmail');
        $this->schoolMessage = 'Campus email verified.';
        unset($this->user);

        $this->dispatch('toast', message: 'Campus email verified.');
    }

    public function changeCampusEmail(CampusVerificationService $campus): void
    {
        $campus->revoke(auth()->user(), app(\App\Services\AuditLogger::class));

        unset($this->user);

        $this->schoolStep = 'form';
        $this->schoolCode = '';
        $this->schoolEmail = '';
        $this->schoolMessage = '';
        $this->schoolError = '';

        $this->dispatch('toast', message: 'Campus verification removed.');
    }

    public function saveBank(BankAccountService $bankAccounts): void
    {
        $this->bankError = '';
        $this->bankMessage = '';

        $this->validate([
            'bankCode' => ['required', Rule::in(array_column($this->banks, 'code'))],
            'accountNumber' => ['required', 'digits:10'],
        ], [
            'bankCode.required' => 'Choose your bank.',
            'bankCode.in' => 'Choose your bank from the list.',
            'accountNumber.digits' => 'Enter a 10-digit account number.',
        ]);

        $bank = collect($this->banks)->firstWhere('code', $this->bankCode);

        try {
            $account = $bankAccounts->save(
                auth()->user(),
                $this->bankCode,
                $bank['name'] ?? 'Bank',
                $this->accountNumber,
            );
        } catch (\InvalidArgumentException $exception) {
            $this->bankError = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->bankError = 'We could not verify that account. Please try again.';

            return;
        }

        $this->reset('bankCode', 'accountNumber');

        unset($this->user);

        $this->bankMessage = $account->is_usable
            ? 'Bank account saved.'
            : 'Account saved. The payout destination is still being reviewed.';

        $this->dispatch('toast', message: 'Bank account saved.');
    }

    public function removeBank(BankAccountService $bankAccounts): void
    {
        $this->bankError = '';
        $this->bankMessage = '';

        $account = $this->user->bankAccount;

        if ($account === null) {
            return;
        }

        $bankAccounts->forget($account);

        unset($this->user);

        $this->bankMessage = 'Bank account removed.';

        $this->loadBanks();
    }

    public function maskedAccount(string $number): string
    {
        return strlen($number) <= 4
            ? $number
            : str_repeat('•', strlen($number) - 4).substr($number, -4);
    }

    private function loadBanks(): void
    {
        try {
            $this->banks = app(PaymentGateway::class)->banks('NG');
        } catch (\Throwable) {
            $this->banks = [];
            $this->bankError = 'We could not load the bank list. Refresh the page to try again.';
        }
    }

    /**
     * Slow down repeated PIN changes per member.
     */
    private function throttlePin(): void
    {
        $key = 'settings-pin:'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'pin' => 'Too many PIN changes. Try again in '.RateLimiter::availableIn($key).' seconds.',
            ]);
        }

        RateLimiter::hit($key, 600);
    }
};
?>

@php($user = $this->user)

<div>
    <header class="flex h-14 items-center gap-2 px-4 pt-safe">
        <a href="{{ route('me') }}" class="icon-btn" aria-label="Back" wire:navigate>
            <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M15 6 9 12l6 6" />
            </svg>
        </a>

        <h1 class="text-[17px] font-bold tracking-tight text-ink">Settings</h1>
    </header>

    <main class="space-y-3 px-4 pb-10 pt-2">
        <section class="card p-5">
            <h2 class="text-[18px] font-semibold text-ink">Account</h2>

            <dl class="mt-3 space-y-2 text-[14px]">
                <div class="flex items-center justify-between gap-4">
                    <dt class="text-muted">Email</dt>
                    <dd class="truncate font-medium text-ink">{{ $user->email }}</dd>
                </div>

                <div class="flex items-center justify-between gap-4">
                    <dt class="text-muted">Username</dt>
                    <dd class="truncate font-medium text-ink">&#64;{{ $user->username }}</dd>
                </div>
            </dl>

            <p class="mt-3 text-[12px] leading-relaxed text-muted">Your username is permanent. Ask an admin if it must change.</p>
        </section>

        <section class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-[18px] font-semibold text-ink">Privacy</h2>
                    <p class="mt-1 text-[13px] leading-relaxed text-muted">
                        Your profile is public to signed-in members. Incognito hides you from the Discover grid only; people can still see you in the feed, comments and chats.
                    </p>
                </div>

                <span @class(['chip shrink-0', 'chip-on' => $this->incognito])>{{ $this->incognito ? 'Incognito' : 'Visible' }}</span>
            </div>

            <div class="mt-4 flex items-center justify-between gap-4 rounded-tile bg-surface p-4">
                <div class="min-w-0">
                    <p class="text-[15px] font-semibold text-ink">Incognito mode</p>
                    <p class="mt-0.5 text-[13px] leading-relaxed text-muted">
                        {{ $this->incognito ? 'You are hidden from Discover.' : 'You appear in Discover.' }}
                    </p>
                </div>

                <x-ui.toggle
                    id="incognito-toggle"
                    wire:model.live="incognito"
                    aria-label="Incognito mode"
                    class="shrink-0"
                />
            </div>
        </section>

        <section class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-[18px] font-semibold text-ink">Security PIN</h2>
                    <p class="mt-1 text-[13px] leading-relaxed text-muted">
                        {{ $this->withdrawEnabled ? 'A 4-digit PIN confirms transfers and withdrawals.' : 'A 4-digit PIN confirms transfers.' }}
                    </p>
                </div>

                <span @class(['chip shrink-0', 'chip-on' => $user->hasPin()])>{{ $user->hasPin() ? 'Set' : 'Not set' }}</span>
            </div>

            @if ($pinMessage !== '')
                <p class="mt-3 rounded-tile bg-success/10 p-3 text-[13px] font-medium text-success" role="status">{{ $pinMessage }}</p>
            @endif

            @if ($pinError !== '')
                <p class="mt-3 rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $pinError }}</p>
            @endif

            @if (! $user->hasPin())
                <form wire:submit="createPin" class="mt-4 space-y-3">
                    <x-ui.field
                        name="pin"
                        label="New PIN"
                        type="password"
                        inputmode="numeric"
                        maxlength="4"
                        wire:model="pin"
                        autocomplete="new-password"
                        required
                    />

                    <x-ui.field
                        name="pinConfirmation"
                        label="Confirm PIN"
                        type="password"
                        inputmode="numeric"
                        maxlength="4"
                        wire:model="pinConfirmation"
                        autocomplete="new-password"
                        required
                    />

                    <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="createPin">Create PIN</x-ui.button>
                </form>
            @else
                <form wire:submit="changePin" class="mt-4 space-y-3">
                    <x-ui.field
                        name="currentPin"
                        label="Current PIN"
                        type="password"
                        inputmode="numeric"
                        maxlength="4"
                        wire:model="currentPin"
                        autocomplete="current-password"
                        required
                    />

                    <x-ui.field
                        name="pin"
                        label="New PIN"
                        type="password"
                        inputmode="numeric"
                        maxlength="4"
                        wire:model="pin"
                        autocomplete="new-password"
                        required
                    />

                    <x-ui.field
                        name="pinConfirmation"
                        label="Confirm new PIN"
                        type="password"
                        inputmode="numeric"
                        maxlength="4"
                        wire:model="pinConfirmation"
                        autocomplete="new-password"
                        required
                    />

                    <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="changePin">Change PIN</x-ui.button>
                </form>
            @endif
        </section>

        <x-push-settings />

        @if ($this->campusEnabled)
            <section class="card p-5">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <h2 class="text-[18px] font-semibold text-ink">Campus email</h2>
                        <p class="mt-1 text-[13px] leading-relaxed text-muted">
                            Verify an institutional email to get a campus badge.
                            @if ($this->withdrawEnabled)
                                It is required before you can withdraw coins.
                            @endif
                        </p>
                    </div>

                    <span @class([
                        'chip shrink-0',
                        'bg-success/10 text-success' => $user->isCampusVerified(),
                    ])>{{ $user->isCampusVerified() ? 'Verified' : 'Not verified' }}</span>
                </div>

                @if ($schoolMessage !== '')
                    <p class="mt-3 rounded-tile bg-success/10 p-3 text-[13px] font-medium text-success" role="status">{{ $schoolMessage }}</p>
                @endif

                @if ($schoolError !== '')
                    <p class="mt-3 rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $schoolError }}</p>
                @endif

                @if ($user->isCampusVerified())
                    <div class="mt-4 rounded-tile bg-surface p-4">
                        <p class="text-[13px] font-semibold uppercase tracking-widest text-muted">Verified institution</p>
                        <p class="mt-1 text-[15px] font-medium text-ink">{{ $user->campus_institution }}</p>
                        <p class="mt-1 break-all text-[13px] text-muted">{{ $user->campus_email_domain }}</p>
                        <p class="mt-2 text-[12px] text-muted">Verified {{ $user->campus_verified_at?->format('j M Y') }}</p>
                    </div>

                    <button type="button" class="btn btn-secondary mt-3 h-10 w-auto px-4 text-[14px]" wire:click="changeCampusEmail">
                        Change campus email
                    </button>
                @elseif ($schoolStep === 'form')
                    <form wire:submit="sendSchoolCode" class="mt-4 space-y-3">
                        <x-ui.field
                            name="schoolEmail"
                            label="Campus email"
                            type="email"
                            wire:model="schoolEmail"
                            placeholder="you@university.edu.ng"
                            autocomplete="email"
                            autocapitalize="none"
                            required
                        />

                        <p class="text-[12px] leading-relaxed text-muted">Only allowlisted .edu.ng domains are accepted. We never contact your school.</p>

                        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="sendSchoolCode">Send code</x-ui.button>
                    </form>
                @else
                    <p class="mt-4 text-[14px] leading-relaxed text-muted">
                        Enter the 6-digit code sent to <span class="font-semibold text-ink">{{ $schoolEmail }}</span>.
                    </p>

                    <form wire:submit="verifySchool" class="mt-4 space-y-3">
                        <x-ui.field
                            name="schoolCode"
                            label="Verification code"
                            inputmode="numeric"
                            maxlength="6"
                            wire:model="schoolCode"
                            autocomplete="one-time-code"
                            required
                        />

                        <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="verifySchool">Verify email</x-ui.button>

                        <div class="flex items-center justify-between gap-3">
                            <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[14px]" wire:click="$set('schoolStep', 'form')">Change email</button>
                            <button type="button" class="btn btn-secondary h-10 w-auto px-4 text-[14px]" wire:click="sendSchoolCode">Resend code</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif

        @if ($this->withdrawEnabled)
            <section class="card p-5">
            <div class="flex items-start justify-between gap-3">
                <div>
                    <h2 class="text-[18px] font-semibold text-ink">Bank account</h2>
                    <p class="mt-1 text-[13px] leading-relaxed text-muted">Where withdrawals are paid. We verify the account name with your bank.</p>
                </div>

                @if ($this->bankAccount !== null)
                    <span @class([
                        'chip shrink-0',
                        'bg-success/10 text-success' => $this->bankAccount->is_usable,
                    ])>{{ $this->bankAccount->is_usable ? 'Ready' : 'Review' }}</span>
                @endif
            </div>

            @if ($bankMessage !== '')
                <p class="mt-3 rounded-tile bg-success/10 p-3 text-[13px] font-medium text-success" role="status">{{ $bankMessage }}</p>
            @endif

            @if ($bankError !== '')
                <p class="mt-3 rounded-tile bg-danger/5 p-3 text-[13px] font-medium leading-relaxed text-danger" role="alert">{{ $bankError }}</p>
            @endif

            @if ($this->bankAccount !== null)
                <div class="mt-4 rounded-tile bg-surface p-4">
                    <p class="text-[15px] font-semibold text-ink">{{ $this->bankAccount->bank_name }}</p>
                    <p class="mt-1 text-[14px] text-muted">{{ $this->maskedAccount($this->bankAccount->account_number) }}</p>
                    <p class="mt-1 text-[14px] font-medium text-ink">{{ $this->bankAccount->account_name }}</p>

                    @if (! $this->bankAccount->is_usable)
                        <p class="mt-2 text-[12px] leading-relaxed text-muted">The payout destination is still being reviewed by our payment partner.</p>
                    @endif
                </div>

                <button
                    type="button"
                    class="btn btn-secondary mt-3 h-10 w-auto px-4 text-[14px] text-danger"
                    wire:click="removeBank"
                    wire:confirm="Remove this bank account? You will need to add it again before your next withdrawal."
                >
                    Remove account
                </button>
            @else
                <form wire:submit="saveBank" class="mt-4 space-y-3">
                    <div>
                        <label for="bankCode" class="mb-1.5 block text-[13px] font-semibold text-ink">Bank</label>

                        <select id="bankCode" wire:model="bankCode" class="field" @disabled($banks === []) required>
                            <option value="">Choose your bank</option>

                            @foreach ($banks as $bank)
                                <option value="{{ $bank['code'] }}">{{ $bank['name'] }}</option>
                            @endforeach
                        </select>

                        @error('bankCode')
                            <p class="mt-1.5 text-[13px] font-medium text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <x-ui.field
                        name="accountNumber"
                        label="Account number"
                        inputmode="numeric"
                        maxlength="10"
                        wire:model="accountNumber"
                        placeholder="0123456789"
                        autocomplete="off"
                        required
                    />

                    <x-ui.button type="submit" class="w-full" wire:loading.attr="disabled" wire:target="saveBank" :disabled="$banks === []">
                        <span wire:loading.remove wire:target="saveBank">Verify and save</span>
                        <span wire:loading wire:target="saveBank">Checking account&hellip;</span>
                    </x-ui.button>
                </form>
            @endif
            </section>
        @endif
    </main>
</div>
