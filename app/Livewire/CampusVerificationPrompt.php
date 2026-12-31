<?php

namespace App\Livewire;

use App\Services\CampusVerificationService;
use Livewire\Component;

class CampusVerificationPrompt extends Component
{
    public bool $show = false;

    public string $step = 'email';

    public string $email = '';

    public string $code = '';

    public string $institution = '';

    public string $message = '';

    public string $error = '';

    public function mount(CampusVerificationService $campus): void
    {
        if (! auth()->check()) {
            return;
        }

        $user = auth()->user();

        if ($user->isAdmin() || $user->isCampusVerified() || ! $campus->enabled()) {
            return;
        }

        if (session()->has('campus_prompt_shown')) {
            return;
        }

        session()->put('campus_prompt_shown', true);

        $this->show = true;
    }

    public function sendCode(CampusVerificationService $campus): void
    {
        $this->error = '';
        $this->message = '';

        $this->validate([
            'email' => ['required', 'email', 'max:255'],
        ], [
            'email.email' => 'Enter a valid campus email address.',
        ]);

        try {
            $this->institution = $campus->institutionFor($this->email);
            $wait = $campus->send(auth()->user(), $this->email);
        } catch (\InvalidArgumentException $exception) {
            $this->error = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->error = 'We could not send the code. Please try again.';

            return;
        }

        $this->email = mb_strtolower(trim($this->email));
        $this->step = 'code';
        $this->message = $wait > 0
            ? 'Wait '.$wait.'s before requesting another code.'
            : 'We sent a 6-digit code to '.$this->email.'.';
    }

    public function verify(CampusVerificationService $campus): void
    {
        $this->error = '';
        $this->message = '';

        $this->validate([
            'code' => ['required', 'digits:6'],
        ], [
            'code.digits' => 'The campus code is six digits.',
        ]);

        try {
            $campus->verify(auth()->user(), $this->email, $this->code);
        } catch (\InvalidArgumentException $exception) {
            $this->error = $exception->getMessage();

            return;
        } catch (\Throwable $exception) {
            report($exception);

            $this->error = 'We could not check that code. Please try again.';

            return;
        }

        $this->show = false;

        $this->dispatch('toast', message: 'Campus email verified.');
        $this->dispatch('campus-verified');
    }

    public function backToEmail(): void
    {
        $this->step = 'email';
        $this->code = '';
        $this->message = '';
        $this->error = '';
    }

    public function dismiss(): void
    {
        $this->show = false;
    }

    public function render()
    {
        return view('livewire.campus-verification-prompt');
    }
}
