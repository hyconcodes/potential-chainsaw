<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name').' Admin' }}</title>

        <meta name="robots" content="noindex, nofollow">

        <link rel="icon" href="/icons/icon-192.png" type="image/png">

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="bg-surface text-ink antialiased">
        <header class="border-b border-line bg-white">
            <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-6">
                <div class="flex items-center gap-3">
                    <x-brand-mark :size="32" />
                    <div class="leading-tight">
                        <p class="text-[15px] font-semibold">{{ config('app.name') }}</p>
                        <p class="text-[13px] text-muted">Admin</p>
                    </div>
                </div>

                <div class="flex items-center gap-4">
                    <span class="hidden text-[13px] text-muted sm:block">{{ auth()->user()?->email }}</span>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="chip">Log out</button>
                    </form>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-6xl px-6 py-8">
            {{ $slot }}
        </main>

        @livewireScripts
    </body>
</html>
