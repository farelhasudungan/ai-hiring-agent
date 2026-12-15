{{-- One shared confirmation dialog. Any form with data-confirm-message opens it before it submits (see ui.js). --}}
<dialog id="confirm-dialog" aria-labelledby="confirm-dialog-heading" class="m-auto w-[calc(100%-2rem)] max-w-md rounded-2xl border border-line bg-paper p-0 text-ink shadow-pop">
    <div class="flex flex-col gap-5 p-6 sm:p-7">
        <div class="flex items-start gap-4">
            <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-danger-bg text-danger-fg"><x-icon name="alert-triangle" class="size-5" /></span>
            <div class="flex min-w-0 flex-col gap-1.5">
                <h2 id="confirm-dialog-heading" class="text-lg font-medium" data-confirm-title>Are you sure?</h2>
                <p class="text-sm text-muted wrap-anywhere" data-confirm-message></p>
            </div>
        </div>
        <div class="flex flex-wrap justify-end gap-3">
            <x-button variant="secondary" data-confirm-cancel autofocus>Cancel</x-button>
            <x-button variant="danger" data-confirm-accept>Confirm</x-button>
        </div>
    </div>
</dialog>
