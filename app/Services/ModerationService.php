<?php

namespace App\Services;

use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

/**
 * Administrative moderation actions. Every action is audit-logged and report
 * resolutions are recorded on the report row.
 */
class ModerationService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PostService $posts,
    ) {}

    public function target(Report $report): User|Post|Comment|Message|null
    {
        return match ($report->reportable_type) {
            User::class => User::query()->find($report->reportable_id),
            Post::class => Post::withTrashed()->find($report->reportable_id),
            Comment::class => Comment::withTrashed()->find($report->reportable_id),
            Message::class => Message::withTrashed()->find($report->reportable_id),
            default => null,
        };
    }

    public function targetAuthor(Report $report): ?User
    {
        $target = $this->target($report);

        return match (true) {
            $target instanceof User => $target,
            $target instanceof Message => $target->sender,
            $target instanceof Post, $target instanceof Comment => $target->user,
            default => null,
        };
    }

    public function isAnonymous(Report $report): bool
    {
        $target = $this->target($report);

        return ($target instanceof Post || $target instanceof Comment) && $target->is_anonymous;
    }

    public function dismiss(Report $report, User $admin): void
    {
        Gate::authorize('manage', $report);

        $report->forceFill([
            'status' => ReportStatus::Dismissed,
            'resolved_by_id' => $admin->getKey(),
            'resolved_at' => now(),
        ])->save();

        $this->audit->record('moderation.report_dismissed', $report, [
            'report_id' => $report->getKey(),
            'target_type' => $report->reportable_type,
            'target_id' => $report->reportable_id,
        ], $admin);
    }

    public function warn(Report $report, User $admin): User
    {
        Gate::authorize('manage', $report);

        $author = $this->requireAuthor($report);

        $this->warnUser($author, $admin, $report);

        $this->resolve($report, $admin);

        return $author;
    }

    public function warnUser(User $target, User $admin, ?Report $report = null): void
    {
        Gate::authorize('moderate', $target);

        $target->forceFill(['warned_at' => now()])->save();

        $this->audit->record('moderation.warned', $target, [
            'report_id' => $report?->getKey(),
        ], $admin);
    }

    public function deleteContent(Report $report, User $admin): void
    {
        Gate::authorize('manage', $report);

        $target = $this->target($report);

        if ($target === null) {
            throw new InvalidArgumentException('That content is already gone.');
        }

        if ($target instanceof User) {
            throw new InvalidArgumentException('Profiles are suspended or banned, not deleted.');
        }

        if ($target instanceof Post) {
            $this->posts->delete($admin, $target);
        } elseif ($target instanceof Comment) {
            $this->posts->deleteComment($admin, $target);
        } else {
            $target->delete();
        }

        $this->audit->record('moderation.content_deleted', $target, [
            'report_id' => $report->getKey(),
            'target_type' => $report->reportable_type,
            'target_id' => $report->reportable_id,
        ], $admin);

        $this->resolve($report, $admin);
    }

    public function suspend(User $target, User $admin, ?Report $report = null): void
    {
        Gate::authorize('moderate', $target);

        $target->forceFill([
            'suspended_at' => now(),
            'banned_at' => null,
        ])->save();

        $this->audit->record('moderation.suspended', $target, [
            'report_id' => $report?->getKey(),
        ], $admin);

        if ($report !== null) {
            $this->resolve($report, $admin);
        }
    }

    public function ban(User $target, User $admin, ?Report $report = null): void
    {
        Gate::authorize('moderate', $target);

        $target->forceFill([
            'banned_at' => now(),
            'suspended_at' => null,
        ])->save();

        $this->audit->record('moderation.banned', $target, [
            'report_id' => $report?->getKey(),
        ], $admin);

        if ($report !== null) {
            $this->resolve($report, $admin);
        }
    }

    public function reinstate(User $target, User $admin): void
    {
        Gate::authorize('moderate', $target);

        $target->forceFill([
            'suspended_at' => null,
            'banned_at' => null,
        ])->save();

        $this->audit->record('moderation.reinstated', $target, [], $admin);
    }

    public function revealAuthor(Report $report, User $admin): User
    {
        Gate::authorize('manage', $report);

        if (! $this->isAnonymous($report)) {
            throw new InvalidArgumentException('Only anonymous content hides its author.');
        }

        $author = $this->requireAuthor($report);

        $this->audit->record('moderation.author_revealed', $report, [
            'report_id' => $report->getKey(),
            'target_type' => $report->reportable_type,
            'target_id' => $report->reportable_id,
            'author_id' => $author->getKey(),
            'author_username' => $author->username,
        ], $admin);

        return $author;
    }

    public function changeUsername(User $target, string $newUsername, User $admin): void
    {
        Gate::authorize('changeUsername', $target);

        $newUsername = strtolower(trim($newUsername));

        if ($target->username === $newUsername) {
            return;
        }

        $taken = User::query()
            ->where('username', $newUsername)
            ->whereKeyNot($target->getKey())
            ->exists();

        if ($taken) {
            throw new InvalidArgumentException('That username is already taken.');
        }

        $oldUsername = $target->username;

        $target->forceFill(['username' => $newUsername])->save();

        $this->audit->record('moderation.username_changed', $target, [
            'old' => $oldUsername,
            'new' => $newUsername,
        ], $admin);
    }

    private function requireAuthor(Report $report): User
    {
        $author = $this->targetAuthor($report);

        if ($author === null) {
            throw new InvalidArgumentException('This item has no author to act on.');
        }

        return $author;
    }

    private function resolve(Report $report, User $admin): void
    {
        $report->forceFill([
            'status' => ReportStatus::Reviewed,
            'resolved_by_id' => $admin->getKey(),
            'resolved_at' => now(),
        ])->save();
    }
}
