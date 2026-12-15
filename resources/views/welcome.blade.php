@php
    $primaryActionUrl = auth()->check() ? route('dashboard') : route('register');

    $navLinks = [
        '#product' => 'Product',
        '#how' => 'How it works',
        '#features' => 'Features',
        '#stories' => 'Stories',
    ];

    $metrics = [
        ['value' => '85%', 'count' => 85, 'suffix' => '%', 'decimals' => 0, 'label' => 'Faster candidate screening', 'description' => 'From weeks in application backlog down to 4 hours of validated dossiers.', 'icon' => 'zap'],
        ['value' => '3.2x', 'count' => 3.2, 'suffix' => 'x', 'decimals' => 1, 'label' => 'High-signal discovery', 'description' => 'Identify exceptional builders overlooked by generic keyword-matching ATS bots.', 'icon' => 'trending-up'],
        ['value' => '100%', 'count' => 100, 'suffix' => '%', 'decimals' => 0, 'label' => 'Human governance', 'description' => 'Zero unreviewed rejections. Every pipeline progression requires recruiter approval.', 'icon' => 'shield-check'],
    ];

    $steps = [
        ['icon' => 'upload', 'title' => 'Bring your candidates', 'description' => 'Drop in PDFs, a ZIP of resumes, or a CSV with Drive links. Duplicates are skipped for you.'],
        ['icon' => 'sparkles', 'title' => 'Let the AI screen', 'description' => 'Every resume is scored against your job requirements, with strengths, gaps and risk flags.'],
        ['icon' => 'user-check', 'title' => 'You make the call', 'description' => 'Shortlist, interview, hire or reject. Nothing moves forward without a recruiter decision.'],
    ];

    $capabilities = [
        ['number' => '01', 'icon' => 'bot', 'title' => 'Autonomous Screening', 'description' => 'Multi-modal verification across GitHub repos, design artifacts, and asynchronous problem solutions.', 'link' => 'Automated signal extraction'],
        ['number' => '02', 'icon' => 'scale', 'title' => 'Zero Bias by Design', 'description' => 'Personal and demographic markers blinded by default. Pure skill assessment aligned with EEOC and NYC LL144 compliance.', 'link' => 'Objective calibration'],
        ['number' => '03', 'icon' => 'user-check', 'title' => 'Human in Control', 'description' => 'Talent leads preserve full operational jurisdiction. Approve interview passes, challenge submissions, or provide contextual feedback.', 'link' => 'Recruiter authority'],
    ];

    $previewRows = [
        ['Dewi Lestari', 'Senior Laravel Developer', 92, 'shortlisted'],
        ['Raka Pratama', 'Backend Engineer', 78, 'scored'],
        ['Sinta Maharani', 'Full Stack Developer', 64, 'scored'],
        ['Bima Aditya', 'DevOps Engineer', 41, 'analyzing'],
    ];

    $footerColumns = [
        'Product' => ['Autonomous Screener', 'Resume Parsing', 'Integrations'],
        'Resources' => ['Documentation', 'API Reference', 'Case Studies'],
        'Company' => ['About Us', 'Careers', 'Contact'],
    ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="scroll-smooth">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>Roku · AI hiring agent</title>

        <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="32x32">
        <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
        <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">

        <x-theme-script />
        @fonts
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    </head>
    <body class="font-geist">
        <a href="#main-content" class="sr-only z-50 rounded-xl bg-ink px-4 py-2 text-paper focus:not-sr-only focus:fixed focus:top-4 focus:left-4">Skip to content</a>

        <header class="sticky top-0 z-40 border-b border-transparent bg-paper/80 backdrop-blur-xl transition-[border-color,box-shadow] duration-300 data-[scrolled=true]:border-line" data-scroll-shadow>
            <div class="mx-auto grid h-16 max-w-5xl grid-cols-[1fr_auto] items-center gap-4 px-6 md:grid-cols-[1fr_auto_1fr]">
                <a href="{{ route('home') }}" class="flex items-center gap-0.5 justify-self-start" aria-label="Roku home">
                    <x-logo />
                </a>

                <nav aria-label="Main navigation" class="hidden items-center gap-7 md:flex">
                    @foreach ($navLinks as $href => $label)
                        <a href="{{ $href }}" class="relative text-xs font-medium text-muted transition hover:text-ink after:absolute after:inset-x-0 after:-bottom-1.5 after:h-px after:origin-left after:scale-x-0 after:bg-ink after:transition-transform after:duration-300 hover:after:scale-x-100">{{ $label }}</a>
                    @endforeach
                </nav>

                <div class="flex items-center gap-2 justify-self-end sm:gap-3">
                    <x-theme-toggle class="size-9" />
                    @auth
                        <x-button size="sm" :href="route('dashboard')" icon="arrow-right" class="max-sm:hidden">Dashboard</x-button>
                    @else
                        <a href="{{ route('login') }}" class="px-2 py-1 text-xs font-medium text-muted transition hover:text-ink max-sm:hidden">Log in</a>
                        <x-button size="sm" :href="route('register')" icon="arrow-right" class="max-sm:hidden">Get started</x-button>
                    @endauth
                    <button type="button" data-open-dialog="landing-menu" aria-haspopup="dialog" aria-label="Open menu" class="flex size-9 items-center justify-center rounded-full border border-line bg-paper text-muted transition hover:text-ink md:hidden">
                        <x-icon name="menu" class="size-[18px]" />
                    </button>
                </div>
            </div>
        </header>

        <dialog id="landing-menu" aria-label="Menu" class="fixed inset-y-0 right-0 left-auto m-0 h-dvh max-h-none w-80 max-w-[calc(100%-2rem)] border-l border-line bg-paper p-0 text-ink shadow-pop">
            <div class="flex h-full flex-col gap-8 p-6">
                <div class="flex items-center justify-between">
                    <x-logo />
                    <button type="button" data-close-dialog aria-label="Close menu" class="flex size-10 items-center justify-center rounded-full border border-line text-muted transition hover:text-ink"><x-icon name="x" class="size-[18px]" /></button>
                </div>
                <ul class="flex flex-col gap-1">
                    @foreach ($navLinks as $href => $label)
                        <li><a href="{{ $href }}" data-close-dialog class="flex min-h-12 items-center justify-between rounded-xl px-3 text-base font-medium transition hover:bg-fill">{{ $label }} <x-icon name="chevron-right" class="size-4 text-subtle" /></a></li>
                    @endforeach
                </ul>
                <div class="mt-auto flex flex-col gap-3">
                    @auth
                        <x-button size="lg" :href="route('dashboard')" icon="arrow-right">Dashboard</x-button>
                    @else
                        <x-button size="lg" :href="route('register')" icon="arrow-right">Get started</x-button>
                        <x-button size="lg" variant="secondary" :href="route('login')">Log in</x-button>
                    @endauth
                </div>
            </div>
        </dialog>

        <main id="main-content" class="flex flex-col items-center gap-8 pb-20" tabindex="-1">
            {{-- Hero --}}
            <section id="product" class="relative flex w-full flex-col items-center overflow-hidden px-6 pt-16 pb-4 text-center sm:pt-24">
                <div class="pointer-events-none absolute inset-x-0 top-0 -z-10 h-[34rem] [background-image:linear-gradient(to_right,var(--color-line)_1px,transparent_1px),linear-gradient(to_bottom,var(--color-line)_1px,transparent_1px)] [background-size:48px_48px] [mask-image:radial-gradient(ellipse_at_50%_0%,black,transparent_70%)] opacity-60" aria-hidden="true"></div>
                <div class="pointer-events-none absolute top-0 left-1/2 -z-10 h-72 w-[42rem] max-w-full -translate-x-1/2 rounded-full bg-brand/20 blur-[120px]" aria-hidden="true"></div>

                <p class="mb-6 inline-flex animate-fade-up items-center gap-2 rounded-full border border-line bg-paper/80 px-3.5 py-1.5 text-xs font-medium text-muted backdrop-blur">
                    <span class="size-1.5 animate-pulse-dot rounded-full bg-success text-success" aria-hidden="true"></span>
                    AI recommends · You decide
                </p>

                <h1 class="max-w-4xl animate-fade-up text-4xl leading-tight font-medium tracking-[-0.04em] [animation-delay:60ms] sm:text-5xl lg:text-[64px] lg:leading-16">
                    <span class="block">Screen candidates in seconds.</span>
                    <span class="block font-normal text-muted">You make the final call.</span>
                </h1>

                <p class="mt-6 max-w-xl animate-fade-up text-base leading-7 text-muted [animation-delay:120ms] sm:text-lg">
                    AI co-pilot parses resumes, verifies engineering footprints, and synthesizes scored dossiers. Recruiters approve with full context.
                </p>

                <div class="mt-8 flex animate-fade-up flex-wrap items-center justify-center gap-3 [animation-delay:180ms]">
                    <x-button size="lg" :href="$primaryActionUrl" icon="arrow-right">Start free trial</x-button>
                    <x-button size="lg" variant="secondary" href="#preview">View product preview</x-button>
                </div>

                {{-- Product preview --}}
                <div id="preview" data-reveal class="mt-16 w-full max-w-4xl scroll-mt-24" style="--reveal-delay: 150ms" aria-hidden="true">
                    <div class="overflow-hidden rounded-2xl border border-line bg-paper text-left shadow-lift">
                        <div class="flex items-center gap-2 border-b border-line bg-fill/60 px-4 py-3">
                            <span class="size-2.5 rounded-full bg-danger/70"></span><span class="size-2.5 rounded-full bg-warning/70"></span><span class="size-2.5 rounded-full bg-success/70"></span>
                            <span class="mx-auto flex h-6 w-48 items-center justify-center rounded-md bg-paper font-mono text-[10px] text-subtle">roku.app/job-postings</span>
                        </div>
                        <div class="grid sm:grid-cols-[13rem_1fr]">
                            <div class="hidden flex-col gap-1 border-r border-line p-4 sm:flex">
                                @foreach ([['layout-dashboard', 'Overview', false], ['briefcase', 'Job postings', true], ['message-square', 'Find candidates', false], ['sparkles', 'AI settings', false]] as [$navIcon, $navLabel, $navActive])
                                    <span @class(['flex items-center gap-2.5 rounded-lg px-3 py-2 text-xs font-medium', 'bg-fill text-ink' => $navActive, 'text-muted' => ! $navActive])><x-icon :name="$navIcon" class="size-4" />{{ $navLabel }}</span>
                                @endforeach
                            </div>
                            <div class="flex flex-col gap-4 p-5 sm:p-6">
                                <div class="flex items-center justify-between gap-3">
                                    <div>
                                        <p class="eyebrow">Senior Laravel Developer</p>
                                        <p class="text-lg font-medium tracking-tight">Candidates</p>
                                    </div>
                                    <span class="inline-flex items-center gap-1.5 rounded-lg bg-brand px-3 py-2 text-xs font-medium text-white"><x-icon name="sparkles" class="size-3.5" />Run AI on all waiting</span>
                                </div>
                                <ul class="flex flex-col divide-y divide-line/70">
                                    @foreach ($previewRows as [$previewName, $previewRole, $previewScore, $previewStatus])
                                        <li class="flex items-center gap-3 py-3">
                                            <x-avatar :name="$previewName" size="sm" />
                                            <div class="min-w-0 flex-1"><p class="truncate text-xs font-medium">{{ $previewName }}</p><p class="truncate text-[11px] text-muted">{{ $previewRole }}</p></div>
                                            <x-badge :tone="$previewScore >= 75 ? 'success' : ($previewScore >= 50 ? 'warning' : 'danger')" class="tabular-nums">{{ $previewScore }}/100</x-badge>
                                            <x-application-status :status="$previewStatus" class="max-sm:hidden" />
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <div class="flex w-full max-w-[684px] flex-col items-center gap-2 overflow-hidden px-6 py-8 sm:p-12">
                <p class="eyebrow">Works with your sources</p>
                <img src="{{ asset('images/landing/hero-integrations.png') }}" alt="Roku agent connecting Gmail, Sheets, Forms and PDF sources to your hiring tools" width="558" height="223" class="h-auto w-full max-w-[558px] dark:opacity-90 dark:brightness-95" loading="lazy">
            </div>

            {{-- Metrics --}}
            <section id="metrics" aria-label="Results" class="grid w-full max-w-[896px] scroll-mt-20 gap-10 px-6 pt-8 sm:grid-cols-3 sm:gap-8 sm:pt-16">
                @foreach ($metrics as $metric)
                    <div data-reveal style="--reveal-delay: {{ $loop->index * 80 }}ms"><div class="card card-hover flex h-full flex-col gap-1.5 p-6">
                        <span class="mb-3 flex size-10 items-center justify-center rounded-xl bg-brand-soft text-brand-fg"><x-icon :name="$metric['icon']" class="size-5" /></span>
                        <p class="text-3xl leading-9 font-medium tracking-[-0.75px] tabular-nums" data-count-up="{{ $metric['count'] }}" data-count-suffix="{{ $metric['suffix'] }}" data-count-decimals="{{ $metric['decimals'] }}">{{ $metric['value'] }}</p>
                        <p class="text-xs leading-4 font-semibold">{{ $metric['label'] }}</p>
                        <p class="text-xs leading-[19.5px] text-muted">{{ $metric['description'] }}</p>
                    </div></div>
                @endforeach
            </section>

            {{-- How it works --}}
            <section id="how" aria-labelledby="how-heading" class="flex w-full max-w-4xl scroll-mt-14 flex-col gap-12 px-6 pt-24 sm:pt-32">
                <div class="flex flex-col gap-2">
                    <p class="eyebrow">How it works</p>
                    <h2 id="how-heading" class="text-3xl leading-9 font-medium tracking-[-0.75px]">From a pile of resumes to a shortlist.</h2>
                </div>
                <ol class="grid gap-6 sm:grid-cols-3">
                    @foreach ($steps as $step)
                        <li data-reveal class="relative flex flex-col gap-3" style="--reveal-delay: {{ $loop->index * 80 }}ms">
                            <span class="flex size-11 items-center justify-center rounded-2xl bg-ink text-paper"><x-icon :name="$step['icon']" class="size-5" /></span>
                            <p class="font-mono text-xs text-subtle">0{{ $loop->iteration }}</p>
                            <h3 class="text-sm leading-5 font-semibold tracking-[-0.35px]">{{ $step['title'] }}</h3>
                            <p class="text-xs leading-[19.5px] text-muted">{{ $step['description'] }}</p>
                        </li>
                    @endforeach
                </ol>
            </section>

            {{-- Capabilities --}}
            <section id="features" aria-labelledby="features-heading" class="flex w-full max-w-4xl scroll-mt-14 flex-col gap-14 px-6 pt-24 pb-16 sm:pt-32 sm:pb-24">
                <div class="flex flex-col gap-2">
                    <p class="eyebrow">Capabilities</p>
                    <h2 id="features-heading" class="text-3xl leading-9 font-medium tracking-[-0.75px]">Everything essential. Zero clutter.</h2>
                    <p class="max-w-lg text-sm leading-5 text-muted">Designed for clarity, rigorous evaluation standards, and recruitment velocity.</p>
                </div>

                <div class="grid gap-6 sm:grid-cols-3">
                    @foreach ($capabilities as $capability)
                        <div data-reveal style="--reveal-delay: {{ $loop->index * 80 }}ms"><article class="card card-hover group flex h-full flex-col justify-between gap-5 p-6">
                            <div class="flex flex-col gap-2">
                                <div class="flex items-center justify-between">
                                    <span class="flex size-10 items-center justify-center rounded-xl bg-fill text-ink transition duration-300 group-hover:bg-brand group-hover:text-white"><x-icon :name="$capability['icon']" class="size-5" /></span>
                                    <p class="font-geist-mono text-xs leading-4 text-subtle">{{ $capability['number'] }}</p>
                                </div>
                                <h3 class="pt-3 text-sm leading-5 font-semibold tracking-[-0.35px]">{{ $capability['title'] }}</h3>
                                <p class="text-xs leading-[19.5px] text-muted">{{ $capability['description'] }}</p>
                            </div>
                            <p class="flex items-center gap-1.5 pt-2 text-xs leading-4 font-medium">
                                {{ $capability['link'] }}
                                <x-icon name="arrow-right" class="size-4 transition-transform duration-200 group-hover:translate-x-1" />
                            </p>
                        </article></div>
                    @endforeach
                </div>
            </section>

            {{-- Testimonial --}}
            <section id="stories" aria-label="Testimonial" class="flex w-full max-w-3xl scroll-mt-14 flex-col items-center gap-6 px-6 py-20 text-center">
                <p class="eyebrow">— Testimonial</p>
                <figure data-reveal class="flex flex-col items-center gap-6">
                    <blockquote class="text-lg leading-7 tracking-[-0.5px] text-balance sm:text-xl">
                        "We scaled our technical organization by 60 engineers last quarter without expanding our talent operations headcount. Roku handled the vetting grunt work while engineering managers retained complete decision authority."
                    </blockquote>
                    <figcaption class="flex items-center gap-3 text-left">
                        <img src="{{ asset('images/landing/testimonial-avatar.jpg') }}" alt="Marcus Vance" width="36" height="36" class="size-9 rounded-xl border border-line object-cover" loading="lazy">
                        <span class="flex flex-col">
                            <span class="text-xs leading-4 font-semibold">Marcus Vance</span>
                            <span class="text-[11px] leading-[16.5px] text-muted">Chief People Officer, CloudVector</span>
                        </span>
                    </figcaption>
                </figure>
            </section>

            {{-- CTA --}}
            <section aria-labelledby="cta-heading" class="relative mx-6 flex w-[calc(100%-3rem)] max-w-4xl flex-col items-center overflow-hidden rounded-3xl border border-white/10 bg-zinc-950 px-6 py-16 text-center text-white sm:px-12">
                <div class="pointer-events-none absolute -top-24 left-1/2 size-80 -translate-x-1/2 rounded-full bg-brand/40 blur-[100px]" aria-hidden="true"></div>
                <p class="relative pb-3 font-geist-mono text-[11px] leading-[16.5px] tracking-[1.1px] text-zinc-400 uppercase">Get started</p>
                <h2 id="cta-heading" class="relative max-w-md text-3xl font-medium tracking-[-0.9px] sm:text-4xl sm:leading-10">Accelerate your hiring bar today.</h2>
                <p class="relative max-w-md pt-3 text-sm leading-5 text-zinc-400">Connect to your existing ATS in less than five minutes. 14-day evaluation with full platform capabilities.</p>

                <div class="relative flex flex-wrap items-center justify-center gap-3 pt-8">
                    <a href="{{ $primaryActionUrl }}" class="group/btn inline-flex min-h-12 items-center justify-center gap-2 rounded-xl bg-white px-6 text-sm font-medium text-zinc-950 transition duration-200 hover:bg-zinc-200 active:scale-[0.98]">
                        Start 14-day trial
                        <x-icon name="arrow-right" class="size-4 transition-transform duration-200 group-hover/btn:translate-x-0.5" />
                    </a>
                    <a href="{{ $primaryActionUrl }}" class="inline-flex min-h-12 items-center justify-center rounded-xl border border-white/20 px-6 text-sm font-medium text-white transition duration-200 hover:bg-white/10 active:scale-[0.98]">
                        Book team demo
                    </a>
                </div>

                <ul class="relative flex flex-wrap items-center justify-center gap-6 pt-8 font-geist-mono text-[11px] leading-[16.5px] text-zinc-500">
                    <li>SOC-2 Certified</li>
                    <li aria-hidden="true">•</li>
                    <li>GDPR Compliant</li>
                    <li aria-hidden="true">•</li>
                    <li>NYC LL144 Audited</li>
                </ul>
            </section>
        </main>

        <footer class="border-t border-line bg-paper pt-16 pb-12">
            <div class="mx-auto flex max-w-4xl flex-col gap-14 px-6">
                <div class="grid grid-cols-2 gap-8 sm:grid-cols-5">
                    <div class="col-span-2 flex flex-col gap-3">
                        <x-logo size="sm" />
                        <p class="max-w-xs text-xs leading-[19.5px] text-muted">Autonomous candidate screening platform with human oversight.</p>
                    </div>

                    @foreach ($footerColumns as $heading => $links)
                        <nav aria-label="{{ $heading }}" class="flex flex-col gap-3">
                            <p class="text-xs leading-4 font-semibold tracking-[-0.3px]">{{ $heading }}</p>
                            <ul class="flex flex-col gap-2.5">
                                @foreach ($links as $link)
                                    <li><a href="#" class="text-xs leading-4 text-muted transition hover:text-ink">{{ $link }}</a></li>
                                @endforeach
                            </ul>
                        </nav>
                    @endforeach
                </div>

                <div class="flex flex-col-reverse gap-4 pt-2 text-xs leading-4 text-subtle sm:flex-row sm:items-center sm:justify-between">
                    <p>© {{ now()->year }} Roku, Inc. All rights reserved.</p>
                    <ul class="flex gap-6">
                        @foreach (['Privacy', 'Terms', 'Security', 'Cookies'] as $legalLink)
                            <li><a href="#" class="transition hover:text-ink">{{ $legalLink }}</a></li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </footer>

    </body>
</html>
