<?php

use App\Enums\ReportReason;
use App\Enums\ReportStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Post;
use App\Models\Report;
use App\Models\User;
use App\Services\ReportService;

function reportSubmissionMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

it('files a report against a post', function () {
    $reporter = reportSubmissionMember();
    $author = reportSubmissionMember();
    $post = Post::factory()->by($author)->create();

    $report = app(ReportService::class)->submit(
        $reporter,
        'post',
        $post->getKey(),
        ReportReason::Spam,
        '  Selling fake tickets  ',
    );

    expect($report->reporter_id)->toBe($reporter->getKey())
        ->and($report->reportable_type)->toBe(Post::class)
        ->and($report->reportable_id)->toBe($post->getKey())
        ->and($report->reason)->toBe(ReportReason::Spam)
        ->and($report->details)->toBe('Selling fake tickets')
        ->and($report->status)->toBe(ReportStatus::Open);
});

it('reuses an open report for the same reporter and target', function () {
    $reporter = reportSubmissionMember();
    $author = reportSubmissionMember();
    $post = Post::factory()->by($author)->create();

    $service = app(ReportService::class);

    $first = $service->submit($reporter, 'post', $post->getKey(), ReportReason::Harassment);
    $second = $service->submit($reporter, 'post', $post->getKey(), ReportReason::Spam);

    expect($second->getKey())->toBe($first->getKey())
        ->and(Report::query()->count())->toBe(1);
});

it('refuses self reports and reports on your own content', function () {
    $member = reportSubmissionMember();
    $post = Post::factory()->by($member)->create();

    $service = app(ReportService::class);

    expect(fn () => $service->submit($member, 'user', $member->getKey(), ReportReason::Other))
        ->toThrow(InvalidArgumentException::class)
        ->and(fn () => $service->submit($member, 'post', $post->getKey(), ReportReason::Spam))
        ->toThrow(InvalidArgumentException::class);
});

it('refuses reports on deleted content', function () {
    $reporter = reportSubmissionMember();
    $post = Post::factory()->by(reportSubmissionMember())->create();
    $post->delete();

    expect(fn () => app(ReportService::class)->submit($reporter, 'post', $post->getKey(), ReportReason::Spam))
        ->toThrow(InvalidArgumentException::class);
});

it('only accepts message reports from the conversation', function () {
    $reporter = reportSubmissionMember();
    $sender = reportSubmissionMember();
    $outsider = reportSubmissionMember();

    $conversation = Conversation::factory()->between($sender, $outsider)->create();
    $message = Message::factory()->from($sender)->create(['conversation_id' => $conversation->getKey()]);

    $service = app(ReportService::class);

    expect(fn () => $service->submit($reporter, 'message', $message->getKey(), ReportReason::Harassment))
        ->toThrow(InvalidArgumentException::class);

    $insideConversation = Conversation::factory()->between($reporter, $sender)->create();
    $visible = Message::factory()->from($sender)->create(['conversation_id' => $insideConversation->getKey()]);

    $report = $service->submit($reporter, 'message', $visible->getKey(), ReportReason::Harassment);

    expect($report->reportable_type)->toBe(Message::class)
        ->and($report->reportable_id)->toBe($visible->getKey());
});

it('caps free-text details at five hundred characters', function () {
    $reporter = reportSubmissionMember();
    $post = Post::factory()->by(reportSubmissionMember())->create();

    expect(fn () => app(ReportService::class)->submit(
        $reporter,
        'post',
        $post->getKey(),
        ReportReason::Other,
        str_repeat('a', 501),
    ))->toThrow(InvalidArgumentException::class);
});
