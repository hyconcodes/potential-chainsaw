<?php

namespace App\Services;

use App\Models\Follow;
use App\Models\User;
use App\Notifications\NewFollowerNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use InvalidArgumentException;

class FollowService
{
    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Follow or unfollow instantly. Returns the new following state.
     */
    public function toggle(User $actor, User $target): bool
    {
        if ($actor->is($target)) {
            throw new InvalidArgumentException('You cannot follow yourself.');
        }

        if ($actor->isBlockedWith($target)) {
            throw new InvalidArgumentException('This member is not available.');
        }

        if (! $target->isOnboarded()) {
            throw new InvalidArgumentException('This member is not available.');
        }

        $existing = Follow::query()
            ->where('follower_id', $actor->getKey())
            ->where('following_id', $target->getKey())
            ->first();

        if ($existing !== null) {
            $existing->delete();

            return false;
        }

        try {
            Follow::query()->create([
                'follower_id' => $actor->getKey(),
                'following_id' => $target->getKey(),
            ]);
        } catch (UniqueConstraintViolationException) {
            // Another request won the race; the member is following either way.
        }

        $this->notifications->send($target, new NewFollowerNotification($actor));

        return true;
    }

    /**
     * @return array{followers: int, following: int}
     */
    public function counts(User $user): array
    {
        return [
            'followers' => $user->followers()->count(),
            'following' => $user->following()->count(),
        ];
    }
}
