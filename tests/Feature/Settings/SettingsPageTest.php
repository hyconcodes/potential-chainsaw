<?php

use App\Enums\OtpPurpose;
use App\Mail\OtpMail;
use App\Models\BankAccount;
use App\Models\CampusEmailDomain;
use App\Models\User;
use App\Services\PinService;
use App\Services\SettingsService;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

function settingsUser(): User
{
    return User::factory()->onboarded()->create([
        'email' => 'student@example.com',
    ])->fresh(['profile.school', 'bankAccount']);
}

it('creates a four-digit PIN from settings', function () {
    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->assertSee('Not set')
        ->set('pin', '4821')
        ->set('pinConfirmation', '4821')
        ->call('createPin')
        ->assertHasNoErrors()
        ->assertSee('Your PIN is set.');

    $user->refresh();

    expect($user->hasPin())->toBeTrue()
        ->and(Hash::check('4821', $user->pin_hash))->toBeTrue();
});

it('rejects a mismatched PIN confirmation', function () {
    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->set('pin', '1111')
        ->set('pinConfirmation', '2222')
        ->call('createPin')
        ->assertHasErrors(['pinConfirmation']);

    expect($user->fresh()->pin_hash)->toBeNull();
});

it('changes a PIN only with the current PIN', function () {
    $user = User::factory()->withPin('1234')->create();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->set('currentPin', '0000')
        ->set('pin', '5678')
        ->set('pinConfirmation', '5678')
        ->call('changePin')
        ->assertSee('That PIN is not correct.');

    Livewire::test('pages::settings')
        ->set('currentPin', '1234')
        ->set('pin', '5678')
        ->set('pinConfirmation', '5678')
        ->call('changePin')
        ->assertHasNoErrors()
        ->assertSee('Your PIN was changed.');

    app(PinService::class)->verify($user->fresh(), '5678');
});

it('verifies a campus email from settings', function () {
    Mail::fake();

    app(SettingsService::class)->set('campus_verification_enabled', true);
    CampusEmailDomain::factory()->create([
        'domain' => 'bouesti.edu.ng',
        'institution_name' => 'Bamidele Olumilua University',
    ]);

    $user = settingsUser();

    $this->actingAs($user);

    $component = Livewire::test('pages::settings')
        ->assertSee('Not verified')
        ->set('schoolEmail', 'Student@BOUESTI.edu.ng')
        ->call('sendSchoolCode')
        ->assertHasNoErrors()
        ->assertSet('schoolStep', 'verify')
        ->assertSet('schoolEmail', 'student@bouesti.edu.ng');

    $mail = Mail::sent(OtpMail::class)->last();

    expect($mail->purpose)->toBe(OtpPurpose::SchoolVerification);

    $component
        ->set('schoolCode', $mail->code)
        ->call('verifySchool')
        ->assertHasNoErrors()
        ->assertSee('Campus email verified.');

    $user->refresh();

    expect($user->campus_email_domain)->toBe('bouesti.edu.ng')
        ->and($user->campus_institution)->toBe('Bamidele Olumilua University')
        ->and($user->isCampusVerified())->toBeTrue()
        ->and($user->school_email)->toBeNull();
});

it('rejects a bad campus code', function () {
    Mail::fake();

    app(SettingsService::class)->set('campus_verification_enabled', true);
    CampusEmailDomain::factory()->create(['domain' => 'bouesti.edu.ng']);

    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->set('schoolEmail', 'student@bouesti.edu.ng')
        ->call('sendSchoolCode')
        ->set('schoolCode', '000000')
        ->call('verifySchool')
        ->assertSee('That code is not valid or has expired.');

    expect($user->fresh()->campus_verified_at)->toBeNull();
});

it('hides all campus verification UI when the feature is off', function () {
    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->assertDontSee('Campus email')
        ->assertDontSee('Verify an institutional email')
        ->assertDontSee('Not verified');
});

it('shows the bank account section only when withdrawals are enabled', function () {
    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')->assertDontSee('Bank account');

    app(SettingsService::class)->set('withdraw_enabled', true);

    Livewire::test('pages::settings')->assertSee('Bank account');
});

it('resolves and saves a bank account', function () {
    app(SettingsService::class)->set('withdraw_enabled', true);

    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->set('bankCode', '058')
        ->set('accountNumber', '0123456789')
        ->call('saveBank')
        ->assertHasNoErrors()
        ->assertSee('Bank account saved.');

    $account = $user->fresh()->bankAccount;

    expect($account)->not->toBeNull()
        ->and($account->bank_name)->toBe('Guaranty Trust Bank')
        ->and($account->account_name)->toBe('TEST ACCOUNT')
        ->and($account->account_number)->toBe('0123456789')
        ->and($account->destination_id)->not->toBeNull();
});

it('rejects a bank account that cannot be resolved', function () {
    app(SettingsService::class)->set('withdraw_enabled', true);

    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->set('bankCode', '058')
        ->set('accountNumber', '12345')
        ->call('saveBank')
        ->assertHasErrors(['accountNumber']);

    Livewire::test('pages::settings')
        ->set('bankCode', '058')
        ->set('accountNumber', '0000000000')
        ->call('saveBank')
        ->assertSee('That account number does not look right.');

    expect(BankAccount::query()->where('user_id', $user->id)->count())->toBe(0);
});

it('removes a saved bank account', function () {
    app(SettingsService::class)->set('withdraw_enabled', true);

    $user = settingsUser();
    BankAccount::factory()->for($user)->create();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->assertSee('Remove account')
        ->call('removeBank')
        ->assertSee('Bank account removed.');

    expect($user->fresh()->bankAccount)->toBeNull();
});

it('turns incognito on and off from settings', function () {
    $user = settingsUser();

    $this->actingAs($user);

    Livewire::test('pages::settings')
        ->assertSet('incognito', false)
        ->set('incognito', true)
        ->assertDispatched('toast', message: 'Incognito on. You are hidden from Discover.');

    expect($user->fresh()->profile->isIncognito())->toBeTrue();

    Livewire::test('pages::settings')
        ->assertSet('incognito', true)
        ->set('incognito', false)
        ->assertDispatched('toast', message: 'Incognito off. You are back in Discover.');

    expect($user->fresh()->profile->isIncognito())->toBeFalse();
});
