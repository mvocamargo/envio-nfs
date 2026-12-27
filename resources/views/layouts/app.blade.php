<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        <title>{{ isset($title) ? $title.' · ' : '' }}{{ config('app.name') }}</title>

        @fonts

        @vite(['resources/css/app.css', 'resources/js/app.js'])
        @livewireStyles
    </head>
    <body class="flex min-h-full flex-col bg-zinc-50 font-sans text-zinc-900 antialiased">
        <a href="#conteudo" class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:rounded focus:bg-white focus:px-3 focus:py-2 focus:shadow">
            Pular para o conteúdo
        </a>

        <header class="border-b border-zinc-200 bg-white">
            <div class="mx-auto flex max-w-5xl flex-wrap items-center justify-between gap-3 px-4 py-4 sm:px-6">
                <a href="{{ url('/') }}" class="text-lg font-semibold tracking-tight">
                    {{ config('app.name') }}
                </a>

                @isset($navigation)
                    <nav aria-label="Navegação principal" class="flex flex-wrap gap-4 text-sm">
                        {{ $navigation }}
                    </nav>
                @endisset
            </div>
        </header>

        <main id="conteudo" class="mx-auto w-full max-w-5xl flex-1 px-4 py-8 sm:px-6">
            {{ $slot }}
        </main>

        <footer class="border-t border-zinc-200 bg-white">
            <div class="mx-auto max-w-5xl px-4 py-4 text-sm text-zinc-500 sm:px-6">
                &copy; {{ now()->year }} Agência VISIA
            </div>
        </footer>

        @livewireScripts
    </body>
</html>
