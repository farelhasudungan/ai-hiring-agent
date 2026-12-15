@props(['name', 'label', 'type' => 'text', 'hint' => null, 'value' => null])

@php($isRequired = $attributes->has('required'))
@php($hasError = $errors->has($name))

<div class="flex flex-col gap-2">
    <label for="{{ $name }}" class="flex items-center gap-2 text-sm font-medium">
        {{ $label }}
        @if ($isRequired)
            <span class="text-danger" aria-hidden="true">*</span>
        @else
            <span class="text-xs font-normal text-muted">Optional</span>
        @endif
    </label>
    <div class="relative">
        <input
            id="{{ $name }}"
            name="{{ $name }}"
            type="{{ $type }}"
            @if ($type !== 'password') value="{{ old($name, $value) }}" @endif
            aria-invalid="{{ $hasError ? 'true' : 'false' }}"
            @if ($hasError) aria-describedby="{{ $name }}-error"
            @elseif ($hint) aria-describedby="{{ $name }}-hint" @endif
            {{ $attributes->class(['field min-h-12', 'pr-12' => $type === 'password', 'animate-shake' => $hasError]) }}
        >
        @if ($type === 'password')
            <button type="button" data-password-toggle aria-label="Show password" aria-pressed="false" class="group absolute inset-y-0 right-1 my-auto flex size-10 items-center justify-center rounded-lg text-muted transition hover:text-ink">
                <x-icon name="eye" class="size-[18px] group-aria-pressed:hidden" />
                <x-icon name="eye-off" class="hidden size-[18px] group-aria-pressed:block" />
            </button>
        @endif
    </div>
    @if ($hint)
        <p id="{{ $name }}-hint" class="text-xs text-muted">{{ $hint }}</p>
    @endif
    @error($name)
        <p id="{{ $name }}-error" role="alert" class="flex animate-fade-in items-start gap-1.5 text-sm text-danger-fg"><x-icon name="alert-circle" class="mt-0.5 size-4" />{{ $message }}</p>
    @enderror
</div>
