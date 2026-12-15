@props(['name', 'size' => 'md'])

@php
    $words = preg_split('/\s+/u', trim((string) $name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $initials = collect($words)
        ->map(fn (string $word): string => (string) preg_replace('/[^\p{L}\p{N}]/u', '', $word))
        ->filter()
        ->take(2)
        ->map(fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
        ->join('') ?: '?';
    $sizes = ['xs' => 'size-6 text-[10px]', 'sm' => 'size-8 text-xs', 'md' => 'size-10 text-sm', 'lg' => 'size-14 text-lg', 'xl' => 'size-16 text-xl'];
@endphp

<span {{ $attributes->class(['avatar', $sizes[$size] ?? $sizes['md']]) }} style="--h: {{ crc32((string) $name) % 360 }}" aria-hidden="true">{{ $initials }}</span>
