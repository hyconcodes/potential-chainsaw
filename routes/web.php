<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\BachsWebhookController;
use App\Http\Controllers\MediaController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\PwaManifestController;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::welcome')->name('welcome');
Route::livewire('/terms', 'pages::legal.terms')->name('legal.terms');
Route::livewire('/privacy', 'pages::legal.privacy')->name('legal.privacy');

Route::get('/manifest.webmanifest', PwaManifestController::class)->name('pwa.manifest');

Route::post('/payments/bachs/webhook', BachsWebhookController::class)->name('payments.webhook');

Route::middleware('guest')->group(function () {
    Route::livewire('/login', 'pages::login')->name('login');
    Route::livewire('/register', 'pages::register')->name('register');
    Route::livewire('/forgot-password', 'pages::forgot-password')->name('password.request');
    Route::livewire('/reset-password/{token}', 'pages::reset-password')->name('password.reset');
});

Route::middleware('auth')->group(function () {
    Route::livewire('/verify-email', 'pages::verify-email')->name('verification.notice');
    Route::post('/logout', LogoutController::class)->name('logout');
});

Route::middleware(['auth', 'verified', 'consent'])->group(function () {
    Route::livewire('/consent', 'pages::consent')->name('consent.show');
    Route::livewire('/onboarding', 'pages::onboarding')->name('onboarding');
    Route::livewire('/u/{username}', 'pages::profiles.show')->name('profiles.show');

    Route::get('/media/{media}', MediaController::class)->name('media.show');

    Route::livewire('/home', 'pages::home')->name('home');
    Route::livewire('/feed', 'pages::feed')->name('feed.index');
    Route::livewire('/feed/compose', 'pages::posts.compose')->name('posts.compose');
    Route::livewire('/posts/{post}', 'pages::posts.show')->name('posts.show');
    Route::livewire('/crushes', 'pages::crushes')->name('crushes.index');
    Route::livewire('/chats', 'pages::chats')->name('chats.index');
    Route::livewire('/chats/{conversation}', 'pages::chats.show')->name('chats.show');
    Route::livewire('/notifications', 'pages::notifications')->name('notifications.index');
    Route::livewire('/me', 'pages::me')->name('me');
    Route::livewire('/wallet', 'pages::wallet')->name('wallet');
    Route::livewire('/settings', 'pages::settings')->name('settings');

    Route::post('/push/subscriptions', [PushSubscriptionController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('push.subscribe');
    Route::delete('/push/subscriptions', [PushSubscriptionController::class, 'destroy'])
        ->middleware('throttle:30,1')
        ->name('push.unsubscribe');

    Route::livewire('/plans', 'pages::plans')->name('plans');
    Route::livewire('/payments/{payment}/return', 'pages::payments.return')->name('payments.return');

    if (config('bachs.fake')) {
        Route::livewire('/payments/fake/{payment}', 'pages::payments.fake-checkout')->name('payments.fake.checkout');
    }
});

Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
    Route::livewire('/plans', 'pages::admin.plans')->name('plans');
    Route::livewire('/settings', 'pages::admin.settings')->name('settings');
    Route::livewire('/avatars', 'pages::admin.avatars')->name('avatars');
    Route::livewire('/schools', 'pages::admin.schools')->name('schools');
    Route::livewire('/campus-domains', 'pages::admin.campus-domains')->name('campus-domains');
    Route::livewire('/school-verifications', 'pages::admin.school-verifications')->name('school-verifications');
    Route::livewire('/withdrawals', 'pages::admin.withdrawals')->name('withdrawals');
    Route::livewire('/ledger', 'pages::admin.ledger')->name('ledger');
    Route::livewire('/crushes', 'pages::admin.crushes')->name('crushes');
    Route::livewire('/crush-types', 'pages::admin.crush-types')->name('crush-types');
    Route::livewire('/reports', 'pages::admin.reports')->name('reports');
    Route::livewire('/users', 'pages::admin.users')->name('users');
    Route::livewire('/email', 'pages::admin.email')->name('email');
    Route::livewire('/audit-log', 'pages::admin.audit-log')->name('audit-log');
});
