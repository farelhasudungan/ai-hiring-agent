<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#ffffff">
    <title>@yield('title', $company->name.' — Karier | Roku')</title>
    <x-theme-script />
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400..500&family=Source+Serif+4:ital,wght@0,400;1,400&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-dvh flex-col bg-canvas font-sans text-ink antialiased">
    <a href="#main" class="sr-only focus:not-sr-only focus:absolute focus:z-50 focus:rounded-full focus:bg-ink focus:p-4 focus:text-canvas">Lewati ke konten</a>

    <header class="relative z-30">
        <nav class="page-width flex min-h-18 flex-wrap items-center justify-between gap-4 py-4" aria-label="Navigasi portal karier {{ $company->name }}">
            <a href="{{ route('company.portal', $company) }}" class="flex items-center gap-3">
                <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-ink font-serif text-lg text-canvas">
                    {{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($company->name, 0, 1)) }}
                </span>
                <span class="flex flex-col">
                    <span class="font-serif text-2xl leading-none tracking-[-0.02em] text-ink">{{ $company->name }}</span>
                    <span class="mt-1 text-xs text-muted">{{ $company->subdomainHost() }}</span>
                </span>
            </a>

            <div class="flex items-center gap-4">
                <a href="{{ route('company.portal', $company) }}" class="text-sm font-[450] text-ink underline-offset-4 hover:underline">
                    Lowongan terbuka
                </a>
                @if (filled($company->website_url))
                    <a href="{{ $company->website_url }}" target="_blank" rel="noopener noreferrer" class="text-sm text-body underline-offset-4 hover:text-ink hover:underline">
                        Situs perusahaan →
                    </a>
                @endif
            </div>
        </nav>
    </header>

    <main id="main" class="flex-1">@yield('content')</main>

    <footer class="mt-20 border-t border-hairline">
        <div class="page-width flex flex-wrap items-center justify-between gap-4 py-10 text-xs text-muted">
            <span>© {{ date('Y') }} {{ $company->name }}</span>
            <span>Portal karier ditenagai oleh <a href="{{ \App\Support\CompanySubdomain::rootUrl() }}" class="font-serif text-sm text-ink underline-offset-4 hover:underline">roku.</a></span>
        </div>
    </footer>

    <button type="button" class="fixed right-[max(1.5rem,env(safe-area-inset-right))] bottom-[max(1.5rem,env(safe-area-inset-bottom))] z-40 flex size-12 items-center justify-center rounded-full border border-hairline bg-elevated text-ink transition-colors hover:bg-surface" data-theme-toggle aria-label="Aktifkan dark mode" aria-pressed="false">
        <x-roku-icon name="sun" class="theme-icon-light" />
        <x-roku-icon name="moon" class="theme-icon-dark" />
    </button>
</body>
</html>
