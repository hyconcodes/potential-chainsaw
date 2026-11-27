<?php

use App\Exceptions\InvalidPinException;
use App\Exceptions\PinLockedException;
use App\Models\User;
use App\Services\PinService;
use Illuminate\Support\Facades\Hash;

it('stores a hashed four-digit PIN', function () {
    $user = User::factory()->create();

    app(PinService::class)->setPin($user, '4821');

    expect($user->fresh()->pin_hash)->not->toBe('4821')
        ->and(Hash::check('4821', $user->fresh()->pin_hash))->toBeTrue()
        ->and(app(PinService::class)->hasPin($user->fresh()))->toBeTrue();
});

it('rejects a PIN that is not exactly four digits', function (string $pin) {
    $user = User::factory()->create();

    expect(fn () => app(PinService::class)->setPin($user, $pin))
        ->toThrow(InvalidArgumentException::class);

    expect($user->fresh()->pin_hash)->toBeNull();
})->with(['123', '12345', 'abcd', '12 4', '']);

it('resets failed attempts after a correct PIN', function () {
    $user = User::factory()->withPin('1234')->create();
    $service = app(PinService::class);

    try {
        $service->verify($user, '0000');
    } catch (InvalidPinException) {
        // expected
    }

    expect($user->fresh()->pin_failed_attempts)->toBe(1);

    $service->verify($user, '1234');

    expect($user->fresh()->pin_failed_attempts)->toBe(0)
        ->and($user->fresh()->pin_locked_until)->toBeNull();
});

it('locks the PIN for fifteen minutes after five wrong attempts', function () {
    $user = User::factory()->withPin('1234')->create();
    $service = app(PinService::class);

    foreach (range(1, 4) as $attempt) {
        try {
            $service->verify($user, '0000');
        } catch (InvalidPinException) {
            // expected
        }

        expect($user->fresh()->pin_failed_attempts)->toBe($attempt)
            ->and($user->fresh()->pin_locked_until)->toBeNull();
    }

    expect(fn () => $service->verify($user, '0000'))
        ->toThrow(InvalidPinException::class);

    $user->refresh();

    expect($user->pin_failed_attempts)->toBe(5)
        ->and($user->pin_locked_until)->not->toBeNull()
        ->and($user->pin_locked_until->isFuture())->toBeTrue();

    expect(fn () => $service->verify($user, '1234'))
        ->toThrow(PinLockedException::class);
});

it('releases the lock after fifteen minutes', function () {
    $user = User::factory()->withPin('1234')->create();

    $this->travel(16)->minutes();

    $user->forceFill([
        'pin_failed_attempts' => 5,
        'pin_locked_until' => now()->subMinute(),
    ])->save();

    app(PinService::class)->verify($user, '1234');

    expect($user->fresh()->pin_failed_attempts)->toBe(0)
        ->and($user->fresh()->pin_locked_until)->toBeNull();
});

it('changes a PIN only when the current PIN is correct', function () {
    $user = User::factory()->withPin('1234')->create();
    $service = app(PinService::class);

    expect(fn () => $service->changePin($user, '9999', '5678'))
        ->toThrow(InvalidPinException::class);

    $service->changePin($user, '1234', '5678');

    $service->verify($user->fresh(), '5678');

    expect($user->fresh()->pin_failed_attempts)->toBe(0);
});
