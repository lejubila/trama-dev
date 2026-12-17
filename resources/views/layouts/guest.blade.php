<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>@demo[{{ __('demo.badge') }}] @enddemo{{ config('app.name', 'Trama') }}</title>

        <link rel="icon" type="image/svg+xml" href="{{ asset('logo_favicon.svg') }}">
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon_32.png') }}">
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon_16.png') }}">
        <link rel="shortcut icon" href="{{ asset('favicon.ico') }}">
        <link rel="apple-touch-icon" sizes="256x256" href="{{ asset('favicon_256.png') }}">
        <meta name="theme-color" content="#1565C0">

        <!-- Fonts -->
        <link rel="preconnect" href="https://fonts.bunny.net">
        <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

        <!-- Scripts -->
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-sans text-gray-900 antialiased">
        <x-demo-banner />
        <div class="min-h-screen flex flex-col sm:justify-center items-center pt-6 sm:pt-0 bg-gray-100">
            <div>
                <a href="/" wire:navigate>
                    <img src="{{ asset('logo_horizontal.svg') }}" alt="Trama Network" class="h-20 w-auto" />
                </a>
            </div>

            <div @class(["w-full mt-6 px-6 py-4 bg-white shadow-md overflow-hidden sm:rounded-lg", "sm:max-w-2xl" => $wide ?? false, "sm:max-w-md" => ! ($wide ?? false)])>
                {{ $slot }}
            </div>

            <p class="mt-4 text-xs text-gray-400" data-testid="app-version">v{{ config('app.version') }}</p>
        </div>
    </body>
</html>
