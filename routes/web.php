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

Route::middleware(['auth', 'can:access-admin'])->group(function () {
    Route::livewire('/admin', 'pages::admin.dashboard')->name('admin.dashboard');
});
