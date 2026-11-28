<?php

namespace App\Services;

use App\Enums\WalletBucket;
use App\Enums\WalletEntryType;
use App\Exceptions\MessagingBlockedException;
use App\Exceptions\SubscriptionRequiredException;
use App\Models\ProfileUnlock;
use App\Models\User;
use App\Notifications\ProfileUnlockedNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class UnlockService
{
    public function __construct(
        private readonly WalletService $wallets,
        private readonly SettingsService $settings,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Charge a viewer for permanent access to a private profile.
     *
     * The unlock row, the viewer's charge, the owner's earning and the platform
     * fee all commit together, with ledger idempotency keys derived from the
     * unlock row so a retry can never charge twice.
     */
    public function unlock(User $viewer, User $owner): ProfileUnlock
    {
        if ($viewer->is($owner)) {
            throw new InvalidArgumentException('You cannot unlock your own profile.');
        }

        if (! $owner->isOnboarded() || ! $owner->profile?->isPrivate()) {
            throw new InvalidArgumentException('Only private profiles can be unlocked.');
        }

        if ($viewer->isBlockedWith($owner)) {
            throw new MessagingBlockedException;
        }

        $existing = $this->existing($viewer, $owner);

        if ($existing !== null) {
            return $existing;
        }

        if (! $viewer->hasSubscribed()) {
            throw new SubscriptionRequiredException('Buy a coin plan before unlocking profiles.');
        }

        $price = max(0, (int) $this->settings->get('unlock_price_coins'));
        $feePercent = min(100, max(0, (int) $this->settings->get('unlock_admin_fee_percent')));
        $adminFee = intdiv($price * $feePercent, 100);
        $ownerShare = $price - $adminFee;

        try {
            $unlock = DB::transaction(function () use ($viewer, $owner, $price, $adminFee, $ownerShare): ProfileUnlock {
                $unlock = ProfileUnlock::query()->create([
                    'viewer_id' => $viewer->getKey(),
                    'owner_id' => $owner->getKey(),
                    'price' => $price,
                    'admin_fee' => $adminFee,
                    'owner_share' => $ownerShare,
                ]);

                if ($price === 0) {
                    return $unlock;
                }

                $viewerWallet = $this->wallets->walletFor($viewer);
                $ownerWallet = $this->wallets->walletFor($owner);
                $platformWallet = $this->wallets->platformWallet();
                $key = 'unlock:'.$unlock->getKey();

                $this->wallets->spend(
                    $viewerWallet,
                    $price,
                    WalletEntryType::UnlockCharge,
                    $key.':viewer',
                    $unlock,
                    $ownerWallet,
                );

                if ($ownerShare > 0) {
                    $this->wallets->credit(
                        $ownerWallet,
                        WalletBucket::Earned,
                        $ownerShare,
                        WalletEntryType::UnlockEarning,
                        $key.':owner',
                        $unlock,
                        $viewerWallet,
                    );
                }

                if ($adminFee > 0) {
                    $this->wallets->credit(
                        $platformWallet,
                        WalletBucket::Earned,
                        $adminFee,
                        WalletEntryType::PlatformFee,
                        $key.':platform',
                        $unlock,
                        $viewerWallet,
                    );
                }

                return $unlock;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            return $this->existing($viewer, $owner) ?? throw new InvalidArgumentException('The unlock could not be completed.');
        }

        $this->notifications->send($owner, new ProfileUnlockedNotification);

        return $unlock;
    }

    public function existing(User $viewer, User $owner): ?ProfileUnlock
    {
        return ProfileUnlock::query()
            ->where('viewer_id', $viewer->getKey())
            ->where('owner_id', $owner->getKey())
            ->first();
    }
}
