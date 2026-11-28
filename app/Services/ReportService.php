<?php

namespace App\Services;

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use InvalidArgumentException;

class ReportService
{
    /**
     * The reportable types a member can flag from the app.
     *
     * @var array<string, class-string>
     */
    private const TYPES = [
        'user' => User::class,
        'post' => Post::class,
        'comment' => Comment::class,
        'message' => Message::class,
    ];

    /**
     * File a report. An open report for the same member and item is reused so
     * repeated taps do not flood the queue.
     */
    public function submit(
        User $reporter,
        string $type,
        int $targetId,
        ReportReason $reason,
        ?string $details = null,
    ): Report {
        $target = $this->resolve($type, $targetId);

        $details = $details !== null ? trim($details) : null;

        if ($details !== null && $details === '') {
            $details = null;
        }

        if ($details !== null && mb_strlen($details) > 500) {
            throw new InvalidArgumentException('Keep the details under 500 characters.');
        }

        $this->assertCanReport($reporter, $target);

        $existing = Report::query()
            ->where('reporter_id', $reporter->getKey())
            ->where('reportable_type', $target->getMorphClass())
            ->where('reportable_id', $target->getKey())
            ->where('status', ReportStatus::Open)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return Report::query()->create([
            'reporter_id' => $reporter->getKey(),
            'reportable_type' => $target->getMorphClass(),
            'reportable_id' => $target->getKey(),
            'reason' => $reason,
            'details' => $details,
            'status' => ReportStatus::Open,
        ]);
    }

    public function resolve(string $type, int $targetId): User|Post|Comment|Message
    {
        $target = match ($type) {
            'user' => User::query()->find($targetId),
            'post' => Post::withTrashed()->find($targetId),
            'comment' => Comment::withTrashed()->find($targetId),
            'message' => Message::withTrashed()->find($targetId),
            default => null,
        };

        if ($target === null) {
            throw new InvalidArgumentException('That item is no longer available.');
        }

        return $target;
    }

    public function assertCanReport(User $reporter, User|Post|Comment|Message $target): void
    {
        if ($target instanceof User) {
            if ($reporter->is($target)) {
                throw new InvalidArgumentException('You cannot report yourself.');
            }

            return;
        }

        if ($target->trashed()) {
            throw new InvalidArgumentException('That item is no longer available.');
        }

        if ($target instanceof Message) {
            $target->loadMissing('conversation');

            $conversation = $target->conversation;

            if ($conversation === null || ! $conversation->involves($reporter)) {
                throw new InvalidArgumentException('That message is not available to you.');
            }

            if ((int) $target->sender_id === (int) $reporter->getKey()) {
                throw new InvalidArgumentException('You cannot report your own message.');
            }

            return;
        }

        if ((int) $target->user_id === (int) $reporter->getKey()) {
            throw new InvalidArgumentException('You cannot report your own content.');
        }
    }
}
