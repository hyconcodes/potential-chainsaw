<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name').' Admin' }}</title>

        <meta name="robots" content="noindex, nofollow">

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="/icons/icon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/icons/icon-16x16.png">
        <link rel="apple-touch-icon" href="/icons/icon-180x180.png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="bg-surface text-ink antialiased">
        <header class="sticky top-0 z-30 border-b border-line bg-white/95 backdrop-blur">
            <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-4 px-4 sm:px-6">
                <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3" wire:navigate>
                    <x-brand-mark :size="32" />

                    <span class="leading-tight">
                        <span class="block text-[15px] font-semibold">{{ config('app.name') }}</span>
                        <span class="block text-[13px] text-muted">Admin</span>
                    </span>
                </a>

                <div class="flex items-center gap-2 sm:gap-4">
                    <a href="{{ route('home') }}" class="chip hidden sm:inline-flex" wire:navigate>View app</a>

                    <span class="hidden text-[13px] text-muted md:block">{{ auth()->user()?->email }}</span>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="chip">Log out</button>
                    </form>
                </div>
            </div>
        </header>

        <div class="mx-auto flex max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:flex-row lg:gap-8 lg:py-8">
            <x-admin-nav />

            <main class="min-w-0 flex-1">
                {{ $slot }}
            </main>
        </div>

        <x-toast />

        @livewireScripts
    </body>
</html>
