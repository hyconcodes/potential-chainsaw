<?php

use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\PwaManifestController;
use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::welcome')->name('welcome');

Route::get('/manifest.webmanifest', PwaManifestController::class)->name('pwa.manifest');

Route::middleware('guest')->group(function () {
    Route::livewire('/login', 'pages::login')->name('login');
    Route::livewire('/register', 'pages::register')->name('register');
    Route::livewire('/forgot-password', 'pages::forgot-password')->name('password.request');
    Route::livewire('/reset-password/{token}', 'pages::reset-password')->name('password.reset');
});

Route::middleware('auth')->group(function () {
    Route::livewire('/home', 'pages::home')->name('home');
    Route::livewire('/feed', 'pages::feed')->name('feed.index');
    Route::livewire('/chats', 'pages::chats')->name('chats.index');
    Route::livewire('/me', 'pages::me')->name('me');

    Route::post('/logout', LogoutController::class)->name('logout');
});

Route::middleware(['auth', 'can:access-admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
    Route::livewire('/plans', 'pages::admin.plans')->name('plans');
    Route::livewire('/settings', 'pages::admin.settings')->name('settings');
    Route::livewire('/avatars', 'pages::admin.avatars')->name('avatars');
    Route::livewire('/audit-log', 'pages::admin.audit-log')->name('audit-log');
});
