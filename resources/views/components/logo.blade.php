@props(['size' => 'md'])

@php
    $tile = $size === 'sm' ? 'size-4 text-[10px] leading-[15px]' : 'size-6 text-[15px] leading-[15px]';
    $word = $size === 'sm' ? 'text-sm' : 'text-sm';
@endphp

<span {{ $attributes->class('inline-flex items-center gap-0.5') }}>
    <span class="flex {{ $tile }} items-center justify-center rounded-xs bg-ink font-bold text-paper" aria-hidden="true">R</span>
    <span class="{{ $word }} font-semibold tracking-[-0.35px]" aria-hidden="true">oku</span>
</span>
