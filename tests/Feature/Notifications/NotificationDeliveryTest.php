<?php

use App\Enums\WithdrawalStatus;
use App\Mail\OtpMail;
use App\Models\BankAccount;
use App\Models\Comment;
use App\Models\Post;
use App\Models\School;
use App\Models\User;
use App\Models\Wallet;
use App\Services\AuditLogger;
use App\Services\ChatService;
use App\Services\FollowService;
use App\Services\Payments\FakeGateway;
use App\Services\Payments\PayoutResult;
use App\Services\PostService;
use App\Services\SchoolVerificationService;
use App\Services\SettingsService;
use App\Services\TransferService;
use App\Services\UnlockService;
use App\Services\WithdrawalService;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    config(['webpush.vapid.public_key' => null]);
});

function notificationMember(array $attributes = []): User
{
    return User::factory()->onboarded()->create($attributes);
}

function notificationData(User $user): array
{
    /** @var DatabaseNotification $notification */
    $notification = $user->notifications()->firstOrFail();

    return $notification->data;
}

function notificationWithdrawalUser(int $earned = 500): User
{
    $user = User::factory()->onboarded()->schoolVerified()->withPin()->create();

    Wallet::factory()->for($user)->withBalances(purchased: 0, earned: $earned)->create();
    BankAccount::factory()->for($user)->create();

    return $user->fresh(['bankAccount']);
}

function notificationWithdrawalsOpen(): void
{
    app(SettingsService::class)->setMany([
        'withdraw_enabled' => true,
        'coin_to_naira_rate' => 2.0,
        'withdraw_min_coins' => 200,
        'withdraw_fee_percent' => 0,
    ]);
}

it('notifies a member of a Hi without revealing the sender or any message text', function () {
    $sender = notificationMember(['name' => 'Chidi Okeke', 'username' => 'chidi']);
    $recipient = notificationMember();

    app(ChatService::class)->sayHi($sender, $recipient);

    $data = notificationData($recipient);

    expect($data)->toHaveKeys(['title', 'body', 'url', 'icon', 'tag'])
        ->and($data['title'])->toBe('New message')
        ->and($data['body'])->toBe('You have a new message.');

    $payload = json_encode($data);

    expect($payload)->not->toContain('Chidi')
        ->and($payload)->not->toContain('chidi')
        ->and($payload)->not->toContain('Hi');
});

it('notifies the recipient of a paid message', function () {
    $sender = User::factory()->subscribed()->onboarded()->create();
    Wallet::factory()->for($sender)->withBalances(30)->create();

    $recipient = notificationMember();

    $conversation = app(ChatService::class)->open($sender, $recipient);
    app(ChatService::class)->sendText($sender, $conversation, 'See you at the library.');

    $data = notificationData($recipient);

    expect($data['title'])->toBe('New message')
        ->and($data['url'])->toBe(route('chats.show', $conversation))
        ->and(json_encode($data))->not->toContain('See you at the library.');
});

it('notifies the owner when their private profile is unlocked', function () {
    $viewer = User::factory()->subscribed()->onboarded()->create();
    Wallet::factory()->for($viewer)->withBalances(100)->create();

    $owner = User::factory()->privateProfile()->create();

    app(UnlockService::class)->unlock($viewer, $owner->fresh());

    expect(notificationData($owner)['title'])->toBe('Profile unlocked');
});

it('notifies a member when someone follows them', function () {
    $follower = notificationMember(['username' => 'follower']);
    $target = notificationMember();

    app(FollowService::class)->toggle($follower, $target);

    $data = notificationData($target);

    expect($data['title'])->toBe('New follower')
        ->and($data['url'])->toBe(route('profiles.show', 'follower'));
});

it('notifies a post author about a like but stays silent for self likes', function () {
    $author = notificationMember();
    $liker = notificationMember();

    $post = Post::factory()->by($author)->create();

    $this->actingAs($liker);

    app(PostService::class)->toggleLike($liker, $post);

    expect(notificationData($author)['body'])->toBe('Someone liked your post.');

    $ownPost = Post::factory()->by($liker)->create();

    app(PostService::class)->toggleLike($liker, $ownPost);

    expect($liker->notifications()->count())->toBe(0);
});

it('notifies the right member for comments and replies', function () {
    $postAuthor = notificationMember();
    $commenter = notificationMember();
    $replier = notificationMember();

    $post = Post::factory()->by($postAuthor)->create();

    $this->actingAs($commenter);
    $comment = app(PostService::class)->addComment($commenter, $post, 'First!');

    $this->actingAs($replier);
    app(PostService::class)->addComment($replier, $post, 'A reply', target: $comment);

    expect(notificationData($postAuthor)['title'])->toBe('New comment')
        ->and($postAuthor->notifications()->count())->toBe(1)
        ->and(notificationData($commenter)['title'])->toBe('New reply');
});

it('notifies a comment author when their comment is liked', function () {
    $postAuthor = notificationMember();
    $commenter = notificationMember();
    $liker = notificationMember();

    $post = Post::factory()->by($postAuthor)->create();
    $comment = Comment::factory()->for($post)->create(['user_id' => $commenter->getKey()]);

    $this->actingAs($liker);

    app(PostService::class)->toggleLike($liker, $comment);

    expect(notificationData($commenter)['body'])->toBe('Someone liked your comment.');
});

it('notifies the recipient of a coin transfer', function () {
    Mail::fake();

    $sender = User::factory()->onboarded()->schoolVerified()->withPin()->create();
    Wallet::factory()->for($sender)->withBalances(purchased: 100, earned: 0)->create();

    $recipient = notificationMember(['username' => 'coinreceiver']);
    $service = app(TransferService::class);

    $service->sendCode($sender);
    $code = Mail::sent(OtpMail::class)->last()->code;

    $service->transfer($sender, 'coinreceiver', 10, '1234', $code);

    expect(notificationData($recipient)['title'])->toBe('Coins received');
});

it('notifies a member when a withdrawal is paid or fails', function () {
    notificationWithdrawalsOpen();

    $paid = notificationWithdrawalUser();
    app(WithdrawalService::class)->request($paid, 200, '1234');

    expect(notificationData($paid)['body'])->toBe('Your withdrawal was paid.');

    app(FakeGateway::class)->queuePayoutResult(PayoutResult::failed('Bank rejected the payout.'));

    $failed = notificationWithdrawalUser();
    $withdrawal = app(WithdrawalService::class)->request($failed, 200, '1234');

    expect($withdrawal->status)->toBe(WithdrawalStatus::Failed)
        ->and(notificationData($failed)['body'])->toBe('Your withdrawal could not be completed.');
});

it('notifies a member when their school email is verified or revoked', function () {
    Mail::fake();

    $school = School::factory()->create();
    $user = notificationMember();
    $user->profile->forceFill(['school_id' => $school->getKey()])->save();

    $service = app(SchoolVerificationService::class);
    $service->send($user, 'student@unilag.edu.ng');
    $code = Mail::sent(OtpMail::class)->last()->code;

    $service->verify($user, 'student@unilag.edu.ng', $code);

    $bodies = $user->notifications()->get()->map(fn ($notification): string => $notification->data['body']);

    expect($bodies)->toContain('Your school email is verified.');

    $service->revoke($user->fresh(), app(AuditLogger::class));

    $bodies = $user->notifications()->get()->map(fn ($notification): string => $notification->data['body']);

    expect($bodies)->toContain('Your school verification was removed.');
});

it('never leaks anonymous authorship through a notification payload', function () {
    $author = notificationMember(['name' => 'Real Name', 'username' => 'realname']);
    $commenter = notificationMember();

    $post = Post::factory()->by($author)->anonymous('User_secret')->create([
        'body' => 'A secret confession body',
    ]);

    $this->actingAs($commenter);
    app(PostService::class)->addComment($commenter, $post, 'I agree');

    $payload = json_encode(notificationData($author));

    expect($payload)->not->toContain('Real Name')
        ->and($payload)->not->toContain('realname')
        ->and($payload)->not->toContain('A secret confession body')
        ->and($payload)->not->toContain('User_secret');
});

it('does not notify suspended or banned members', function () {
    $sender = notificationMember();
    $suspended = User::factory()->onboarded()->suspended()->create();

    app(ChatService::class)->sayHi($sender, $suspended);

    expect($suspended->notifications()->count())->toBe(0);
});
