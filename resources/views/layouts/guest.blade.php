<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, maximum-scale=1.0, user-scalable=no">
        <meta name="color-scheme" content="light">

        <title>{{ $title ?? config('app.name') }}</title>

        @vite(['resources/css/app.css', 'resources/js/app.js'])

        @livewireStyles
    </head>
    <body class="h-full bg-slate-100 text-slate-900 antialiased select-none">
        <div class="mx-auto flex min-h-full max-w-md flex-col">
            <header class="bg-slate-900 px-4 pb-4 text-white" style="padding-top: max(1.25rem, env(safe-area-inset-top))">
                <h1 class="text-xl font-semibold tracking-tight">{{ config('app.name') }}</h1>
                <p class="text-xs text-slate-400">Inventaris gudang berbasis scan</p>
            </header>

            <main class="flex-1 px-4 py-6">
                {{ $slot }}
            </main>
        </div>

        @livewireScripts
    </body>
</html>
