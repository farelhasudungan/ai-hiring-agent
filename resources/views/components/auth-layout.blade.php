@props(['title', 'eyebrow', 'description'])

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
    <body class="min-h-screen bg-canvas">
        <div class="grid min-h-screen lg:grid-cols-[minmax(0,5fr)_minmax(0,6fr)]">
            <aside class="relative hidden overflow-hidden bg-zinc-950 p-12 text-white lg:flex lg:flex-col lg:justify-between xl:p-16" aria-hidden="true">
                <div class="pointer-events-none absolute inset-0 opacity-60 [background-image:linear-gradient(to_right,rgb(255_255_255/0.05)_1px,transparent_1px),linear-gradient(to_bottom,rgb(255_255_255/0.05)_1px,transparent_1px)] [background-size:44px_44px] [mask-image:radial-gradient(ellipse_at_30%_20%,black,transparent_75%)]"></div>
                <div class="pointer-events-none absolute -top-32 -left-24 size-[28rem] rounded-full bg-brand/30 blur-[110px]"></div>
                <div class="pointer-events-none absolute -right-24 -bottom-32 size-[26rem] rounded-full bg-violet-500/20 blur-[110px]"></div>

                <div class="relative flex items-center gap-0.5">
                    <span class="flex size-6 items-center justify-center rounded-xs bg-white text-[15px] leading-[15px] font-bold text-zinc-950">R</span>
                    <span class="text-sm font-semibold tracking-[-0.35px]">oku</span>
                </div>

                <div class="relative flex flex-col gap-10">
                    <h2 class="max-w-md text-4xl leading-[1.1] font-medium tracking-[-0.04em] xl:text-5xl">
                        Screen candidates in seconds.
                        <span class="block font-normal text-zinc-500">You make the final call.</span>
                    </h2>

                    <div class="animate-float max-w-sm rounded-2xl border border-white/10 bg-white/[0.06] p-4 shadow-pop backdrop-blur-md">
                        <div class="flex items-center gap-3">
                            <span class="flex size-10 items-center justify-center rounded-full bg-sky-400/20 text-sm font-semibold text-sky-200">DL</span>
                            <div class="min-w-0 flex-1">
                                <p class="text-sm font-medium">Dewi Lestari</p>
                                <p class="text-xs text-zinc-400">Senior Laravel Developer</p>
                            </div>
                            <span class="rounded-full bg-emerald-400/15 px-2.5 py-1 text-xs font-medium text-emerald-300">92 / 100</span>
                        </div>
                        <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-white/10">
                            <div class="h-full w-[92%] origin-left animate-bar-grow rounded-full bg-gradient-to-r from-brand to-emerald-400"></div>
                        </div>
                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @foreach (['Laravel', 'PostgreSQL', 'Docker'] as $skill)
                                <span class="rounded-full bg-white/10 px-2.5 py-1 text-[11px] text-zinc-300">{{ $skill }}</span>
                            @endforeach
                        </div>
                    </div>

                    <ul class="flex max-w-md flex-col gap-4 text-sm text-zinc-300">
                        @foreach ([['sparkles', 'AI scores every candidate against your job requirements.'], ['shield-check', 'Only a recruiter shortlists, interviews, hires or rejects.'], ['layers', 'Claude, OpenAI, Gemini or OpenRouter, with automatic fallback.']] as [$icon, $text])
                            <li class="flex items-start gap-3">
                                <span class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg bg-white/10 text-zinc-200"><x-icon :name="$icon" class="size-4" /></span>
                                <span class="leading-6">{{ $text }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <p class="relative font-mono text-[11px] tracking-[0.1em] text-zinc-500 uppercase">AI recommends · You decide</p>
            </aside>

            <div class="relative flex min-h-screen flex-col items-center justify-center gap-8 px-4 py-10 sm:px-8">
                <div class="absolute top-4 right-4 sm:top-6 sm:right-6"><x-theme-toggle /></div>

                <a href="{{ route('home') }}" class="flex items-center gap-0.5 lg:hidden" aria-label="Roku home">
                    <x-logo />
                </a>

                <main class="flex w-full max-w-md animate-fade-up flex-col gap-8 rounded-2xl border border-line bg-paper px-6 py-8 shadow-card sm:p-10 lg:border-transparent lg:bg-transparent lg:p-0 lg:shadow-none" aria-labelledby="form-heading">
                    <div class="flex flex-col gap-3">
                        <p class="eyebrow">{{ $eyebrow }}</p>
                        <h1 id="form-heading" class="text-3xl leading-9 font-medium tracking-[-0.75px]">{{ $title }}</h1>
                        <p class="text-sm leading-6 text-muted">{{ $description }}</p>
                    </div>

                    {{ $slot }}
                </main>

                <a href="{{ route('home') }}" class="group hidden items-center gap-1.5 text-sm text-muted transition hover:text-ink lg:inline-flex">
                    <x-icon name="arrow-left" class="size-4 transition-transform duration-200 group-hover:-translate-x-0.5" />
                    Back to home
                </a>
            </div>
        </div>

        <x-toast-region />
    </body>
</html>
