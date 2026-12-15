@props(['title', 'flush' => false])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title>{{ $title }} · Roku</title>
        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
        <x-theme-script />
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="min-h-screen">
        <a href="#main-content" class="sr-only z-50 rounded-xl bg-ink px-4 py-2 text-paper focus:not-sr-only focus:fixed focus:top-4 focus:left-4">Skip to content</a>

        <aside class="fixed inset-y-0 left-0 hidden w-64 overflow-y-auto border-r border-line bg-paper [view-transition-name:app-sidebar] lg:block xl:w-72" aria-label="Sidebar">
            <x-dashboard-sidebar :user="auth()->user()" />
        </aside>

        <dialog id="workspace-menu" aria-label="Workspace menu" class="fixed inset-y-0 left-0 m-0 h-dvh max-h-none w-80 max-w-[calc(100%-2rem)] overflow-y-auto border-r border-line bg-paper text-ink shadow-pop">
            <div class="flex justify-end px-4 pt-4">
                <button type="button" data-close-workspace-menu aria-label="Close menu" class="flex size-10 items-center justify-center rounded-full border border-line text-muted transition hover:border-subtle/60 hover:text-ink">
                    <x-icon name="x" class="size-[18px]" />
                </button>
            </div>
            <x-dashboard-sidebar :user="auth()->user()" />
        </dialog>

        <div class="min-w-0 lg:pl-64 xl:pl-72">
            <header class="sticky top-0 z-30 flex h-16 items-center justify-between gap-4 border-b border-line/70 bg-canvas/80 px-4 backdrop-blur-xl transition-shadow duration-300 [view-transition-name:app-header] data-[scrolled=true]:shadow-[0_10px_30px_-18px_rgb(0_0_0/0.25)] sm:px-8 xl:px-12" data-scroll-shadow>
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" data-open-workspace-menu aria-controls="workspace-menu" aria-expanded="false" aria-haspopup="dialog" aria-label="Open navigation menu" class="flex size-10 shrink-0 items-center justify-center rounded-full border border-line bg-paper text-muted transition hover:border-subtle/60 hover:text-ink lg:hidden">
                        <x-icon name="menu" class="size-[18px]" />
                    </button>
                    <p class="flex min-w-0 items-center gap-2 text-sm">
                        <span class="hidden items-center gap-2 text-muted sm:inline-flex">Workspace <x-icon name="chevron-right" class="size-3.5 text-subtle" /></span>
                        <span class="truncate font-medium">{{ $title }}</span>
                    </p>
                </div>
                <x-theme-toggle />
            </header>

            <main id="main-content" @class(['flex flex-col', 'mx-auto max-w-7xl animate-fade-up gap-6 px-4 py-8 sm:px-8 sm:py-10 xl:px-12' => ! $flush, 'h-[calc(100dvh-4rem)] animate-fade-in overflow-hidden' => $flush]) tabindex="-1">
                {{ $slot }}
            </main>
        </div>

        <x-toast-region />
        <x-confirm-dialog />
    </body>
</html>
