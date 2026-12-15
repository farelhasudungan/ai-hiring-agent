<button type="button" data-theme-toggle aria-label="Toggle dark mode" aria-pressed="false" {{ $attributes->class('relative inline-flex size-10 shrink-0 items-center justify-center rounded-full border border-line bg-paper text-muted transition duration-200 hover:border-subtle/60 hover:text-ink') }}>
    <x-icon name="sun" class="size-[18px] scale-100 rotate-0 transition duration-300 dark:scale-0 dark:-rotate-90" />
    <x-icon name="moon" class="absolute size-[18px] scale-0 rotate-90 transition duration-300 dark:scale-100 dark:rotate-0" />
</button>
