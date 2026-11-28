<?php

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\AuditLog;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Services\ModerationService;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

function moderationQueueMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

function moderationReport(Post $post, User $reporter): Report
{
    return Report::factory()->create([
        'reporter_id' => $reporter->getKey(),
        'reportable_type' => Post::class,
        'reportable_id' => $post->getKey(),
        'reason' => ReportReason::Spam,
        'status' => ReportStatus::Open,
    ]);
}

it('dismisses a report and records who did it', function () {
    $admin = User::factory()->admin()->create();
    $reporter = moderationQueueMember();
    $post = Post::factory()->by(moderationQueueMember())->create();
    $report = moderationReport($post, $reporter);

    $this->actingAs($admin);

    Livewire::test('pages::admin.reports')
        ->assertSee('Spam or fake account')
        ->call('dismiss', $report->getKey())
        ->assertDispatched('toast');

    $report->refresh();

    expect($report->status)->toBe(ReportStatus::Dismissed)
        ->and($report->resolved_by_id)->toBe($admin->getKey())
        ->and($report->resolved_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'moderation.report_dismissed')->exists())->toBeTrue();
});

it('deletes reported content and marks the report reviewed', function () {
    $admin = User::factory()->admin()->create();
    $reporter = moderationQueueMember();
    $post = Post::factory()->by(moderationQueueMember())->create();
    $report = moderationReport($post, $reporter);

    $this->actingAs($admin);

    Livewire::test('pages::admin.reports')
        ->call('deleteContent', $report->getKey());

    expect($post->fresh()->trashed())->toBeTrue()
        ->and($report->fresh()->status)->toBe(ReportStatus::Reviewed)
        ->and(AuditLog::query()->where('action', 'moderation.content_deleted')->exists())->toBeTrue();
});

it('never shows an anonymous author until the admin reveals them', function () {
    $admin = User::factory()->admin()->create();
    $reporter = moderationQueueMember();
    $author = moderationQueueMember(['username' => 'hidden_writer']);
    $post = Post::factory()->by($author)->anonymous('User_hidden')->create();
    $report = moderationReport($post, $reporter);

    $this->actingAs($admin);

    Livewire::test('pages::admin.reports')
        ->assertSee('User_hidden')
        ->assertDontSee('hidden_writer')
        ->call('reveal', $report->getKey())
        ->assertSee('hidden_writer')
        ->assertSet('revealed.'.$report->getKey(), 'hidden_writer');

    $audit = AuditLog::query()->where('action', 'moderation.author_revealed')->firstOrFail();

    expect($audit->meta['author_id'])->toBe($author->getKey())
        ->and($audit->meta['author_username'])->toBe('hidden_writer')
        ->and($audit->meta['report_id'])->toBe($report->getKey());
});

it('refuses to reveal a non-anonymous author', function () {
    $admin = User::factory()->admin()->create();
    $post = Post::factory()->by(moderationQueueMember())->create();
    $report = moderationReport($post, moderationQueueMember());

    $this->actingAs($admin);

    expect(fn () => app(ModerationService::class)->revealAuthor($report, $admin))
        ->toThrow(InvalidArgumentException::class)
        ->and(AuditLog::query()->where('action', 'moderation.author_revealed')->exists())->toBeFalse();
});

it('warns, suspends and bans the author from a report', function () {
    $admin = User::factory()->admin()->create();
    $author = moderationQueueMember();
    $post = Post::factory()->by($author)->create();
    $report = moderationReport($post, moderationQueueMember());

    $this->actingAs($admin);

    Livewire::test('pages::admin.reports')->call('warn', $report->getKey());

    expect($author->fresh()->warned_at)->not->toBeNull();

    Livewire::test('pages::admin.reports')->call('suspend', $report->getKey());

    expect($author->fresh()->suspended_at)->not->toBeNull()
        ->and($report->fresh()->status)->toBe(ReportStatus::Reviewed)
        ->and(AuditLog::query()->where('action', 'moderation.suspended')->exists())->toBeTrue();

    Livewire::test('pages::admin.reports')->call('ban', $report->getKey());

    expect($author->fresh()->banned_at)->not->toBeNull()
        ->and($author->fresh()->suspended_at)->toBeNull()
        ->and(AuditLog::query()->where('action', 'moderation.banned')->exists())->toBeTrue();
});

it('forbids moderators from acting on themselves or another admin', function () {
    $admin = User::factory()->admin()->create();
    $otherAdmin = User::factory()->admin()->create();

    $this->actingAs($admin);

    $service = app(ModerationService::class);

    expect(fn () => $service->suspend($admin, $admin))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => $service->ban($otherAdmin, $admin))
        ->toThrow(AuthorizationException::class);
});
