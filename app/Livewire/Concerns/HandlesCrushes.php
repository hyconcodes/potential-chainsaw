<?php

namespace App\Livewire\Concerns;

use App\Exceptions\InsufficientCoinsException;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\CrushType;
use App\Models\User;
use App\Services\CrushService;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Computed;

trait HandlesCrushes
{
    public ?int $crushRecipientId = null;

    public ?int $crushTypeId = null;

    public function openCrush(int $userId): void
    {
        if ($userId === (int) auth()->id()) {
            return;
        }

        $this->crushRecipientId = $userId;
        $this->crushTypeId = $this->crushTypes->first()?->getKey();

        unset($this->crushRecipient, $this->hasPendingCrush);

        $this->dispatch('open-sheet', name: 'crush');
    }

    #[Computed]
    public function crushRecipient(): ?User
    {
        if ($this->crushRecipientId === null) {
            return null;
        }

        return User::query()
            ->with(['profile.avatar', 'profile.profilePicture'])
            ->find($this->crushRecipientId);
    }

    /**
     * @return Collection<int, CrushType>
     */
    #[Computed]
    public function crushTypes(): Collection
    {
        return CrushType::query()
            ->active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function hasPendingCrush(): bool
    {
        $recipient = $this->crushRecipient;

        if ($recipient === null) {
            return false;
        }

        return app(CrushService::class)->pendingBetween(auth()->user(), $recipient) !== null;
    }

    #[Computed]
    public function crushWalletBalance(): int
    {
        return (int) (auth()->user()->wallet?->total() ?? 0);
    }

    public function sendCrush(): void
    {
        $recipient = $this->crushRecipient;

        if ($recipient === null) {
            return;
        }

        $type = CrushType::query()
            ->active()
            ->whereKey($this->crushTypeId)
            ->firstOrFail();

        try {
            app(CrushService::class)->send(auth()->user(), $recipient, $type);
        } catch (SubscriptionRequiredException) {
            $this->dispatch(
                'toast',
                message: 'Buy a coin plan before sending Crushes.',
                actionLabel: 'See plans',
                actionUrl: route('plans'),
            );

            return;
        } catch (InsufficientCoinsException $exception) {
            $this->dispatch(
                'toast',
                message: "Not enough coins. You need {$exception->required}.",
                actionLabel: 'Top up',
                actionUrl: route('plans'),
            );

            return;
        } catch (MessagingBlockedException|InvalidArgumentException $exception) {
            $this->dispatch('toast', message: $exception->getMessage());

            return;
        }

        $this->dispatch('close-sheet');
        $this->dispatch('toast', message: 'Crush sent.');

        session()->flash('push-prompt', true);

        unset($this->crushRecipient, $this->hasPendingCrush, $this->crushWalletBalance);
    }

    public function closeCrush(): void
    {
        $this->crushRecipientId = null;
        $this->crushTypeId = null;

        unset($this->crushRecipient, $this->hasPendingCrush);

        $this->dispatch('close-sheet');
    }
}
