@php
    $toasts = collect([
        ['type' => 'success', 'message' => session('status')],
        ['type' => 'success', 'message' => session('connection_status')],
        ['type' => 'error', 'message' => session('error')],
        ['type' => 'error', 'message' => $errors->any() ? 'Please check the highlighted fields and try again.' : null],
    ])->filter(fn (array $toast): bool => filled($toast['message']))->values();
@endphp

<div id="toast-region" data-toasts="{{ $toasts->toJson() }}" class="pointer-events-none fixed inset-x-4 top-4 z-[60] flex flex-col items-end gap-3 sm:left-auto sm:w-[26rem]" aria-live="polite"></div>

<template id="toast-icons">
    <span data-toast-icon="success"><x-icon name="check-circle" class="size-5" /></span>
    <span data-toast-icon="error"><x-icon name="alert-circle" class="size-5" /></span>
    <span data-toast-icon="warning"><x-icon name="alert-triangle" class="size-5" /></span>
    <span data-toast-icon="close"><x-icon name="x" class="size-4" /></span>
    <span data-toast-icon="copy"><x-icon name="copy" class="size-3.5" /></span>
    <span data-toast-icon="check"><x-icon name="check" class="size-3.5" /></span>
    <span data-toast-icon="chevron-down"><x-icon name="chevron-down" class="size-3.5" /></span>
    <span data-toast-icon="bot"><x-icon name="bot" class="size-4" /></span>
    <span data-toast-icon="sparkles"><x-icon name="sparkles" class="size-4" /></span>
</template>
