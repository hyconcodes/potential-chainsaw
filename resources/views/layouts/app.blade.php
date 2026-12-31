<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ $title ?? config('app.name') }}</title>

        <meta name="theme-color" content="#FFFFFF">
        <meta name="apple-mobile-web-app-capable" content="yes">
        <meta name="apple-mobile-web-app-status-bar-style" content="default">
        <meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">

        <link rel="manifest" href="{{ route('pwa.manifest') }}">
        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" type="image/png" sizes="32x32" href="/icons/icon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/icons/icon-16x16.png">
        <link rel="apple-touch-icon" href="/icons/icon-180x180.png">

        @if (filled(config('webpush.vapid.public_key')))
            <meta name="vapid-public-key" content="{{ config('webpush.vapid.public_key') }}">
        @endif

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="bg-surface text-ink antialiased">
        <x-offline-banner />

        <div class="mx-auto min-h-dvh w-full max-w-[480px] bg-canvas pb-28 md:my-6 md:min-h-[calc(100dvh-3rem)] md:rounded-sheet md:shadow-soft">
            {{ $slot }}
        </div>

        <x-bottom-dock />

        <x-toast />

        <x-push-prompt :auto="session('push-prompt', false)" />

        @livewire('campus-verification-prompt')

        @livewireScripts
    </body>
</html>
