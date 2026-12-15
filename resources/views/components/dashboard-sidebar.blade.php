@props(['user'])

@php
    $items = [
        ['route' => 'dashboard', 'pattern' => 'dashboard', 'label' => 'Overview', 'icon' => 'layout-dashboard', 'needsCompany' => false],
        ['route' => 'job-postings.index', 'pattern' => 'job-postings.*', 'label' => 'Job postings', 'icon' => 'briefcase', 'needsCompany' => true],
        ['route' => 'chat.index', 'pattern' => 'chat.*', 'label' => 'Find candidates', 'icon' => 'message-square', 'needsCompany' => true],
        ['route' => 'settings.ai.edit', 'pattern' => 'settings.ai.*', 'label' => 'AI settings', 'icon' => 'sparkles', 'needsCompany' => true],
    ];
@endphp

<div class="flex min-h-full flex-col gap-8 p-5">
    <a href="{{ route('dashboard') }}" class="group flex min-h-12 items-center gap-3 rounded-xl px-3" aria-label="Roku workspace">
        <span class="flex size-6 shrink-0 items-center justify-center rounded-xs bg-ink text-[15px] leading-[15px] font-bold text-paper transition duration-300 group-hover:-rotate-6 group-hover:scale-110" aria-hidden="true">R</span>
        <span class="text-sm leading-5 font-semibold tracking-[-0.35px]">Roku<span class="block text-xs font-normal tracking-normal text-muted">Your hiring workspace</span></span>
    </a>

    <nav aria-label="Workspace navigation" class="flex flex-col gap-1">
        <p class="eyebrow px-3.5 pb-2">Workspace</p>
        @foreach ($items as $item)
            @continue($item['needsCompany'] && ! $user->company_id)
            @php($active = request()->routeIs($item['pattern']))
            <a href="{{ route($item['route']) }}" @if ($active) aria-current="page" @endif
                @class(['group relative flex min-h-11 items-center gap-3 rounded-xl px-3.5 text-sm font-medium transition-colors duration-200', 'bg-fill text-ink' => $active, 'text-muted hover:bg-fill/70 hover:text-ink' => ! $active])>
                @if ($active)
                    <span class="absolute inset-y-2.5 left-0 w-[3px] rounded-r-full bg-brand" aria-hidden="true"></span>
                @endif
                <x-icon :name="$item['icon']" class="size-[18px] transition duration-200 group-hover:scale-110 {{ $active ? 'text-brand-fg' : '' }}" />
                {{ $item['label'] }}
            </a>
        @endforeach
    </nav>

    <div class="mt-auto flex flex-col gap-3 border-t border-line pt-5">
        <div class="flex min-w-0 items-center gap-3 rounded-xl p-2">
            <x-avatar :name="$user->name" />
            <div class="min-w-0">
                <p class="truncate text-sm font-medium">{{ $user->name }}</p>
                <p class="truncate text-xs text-muted">{{ $user->email }}</p>
            </div>
        </div>
        <form action="{{ route('logout') }}" method="POST">
            @csrf
            <button type="submit" class="group flex min-h-11 w-full items-center gap-3 rounded-xl px-3.5 text-sm text-muted transition hover:bg-fill hover:text-ink">
                <x-icon name="log-out" class="size-[18px] transition-transform duration-200 group-hover:translate-x-0.5" />
                Log out
            </button>
        </form>
    </div>
</div>
