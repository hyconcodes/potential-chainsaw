<?php

use App\Enums\OtpPurpose;
use App\Mail\AdminBroadcastMail;
use App\Mail\OtpMail;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

/**
 * Send a mailable through the log transport and return the raw message.
 */
function captureMailedMessage(callable $send): string
{
    $path = storage_path('framework/testing/mail-capture.log');

    File::ensureDirectoryExists(dirname($path));
    File::put($path, '');

    config([
        'mail.default' => 'log',
        'mail.mailers.log.channel' => 'mail-capture',
        'logging.channels.mail-capture' => ['driver' => 'single', 'path' => $path],
    ]);

    $send();

    $message = File::get($path);

    File::delete($path);

    return $message;
}

it('embeds the brand logo in the verification email instead of a local URL', function () {
    $message = captureMailedMessage(fn () => Mail::to('member@example.com')
        ->send(new OtpMail('123456', OtpPurpose::EmailVerification)));

    expect($message)
        ->toContain('src="cid:')
        ->toContain('Content-Type: image/png; name=email-logo.png')
        ->not->toContain('potential-chainsaw.test/logo');
});

it('embeds the brand logo in admin broadcast emails', function () {
    $message = captureMailedMessage(fn () => Mail::to('member@example.com')
        ->send(new AdminBroadcastMail('Campus update', 'Hello there.')));

    expect($message)
        ->toContain('src="cid:')
        ->toContain('Content-Type: image/png; name=email-logo.png')
        ->not->toContain('potential-chainsaw.test/logo');
});

it('routes replies from every outgoing email to the public address', function () {
    expect(config('mail.reply_to.address'))->toBe('barnee.app@gmail.com');

    $message = captureMailedMessage(fn () => Mail::to('member@example.com')
        ->send(new OtpMail('123456', OtpPurpose::EmailVerification)));

    expect($message)->toContain('Reply-To: Barnee <barnee.app@gmail.com>');
});
