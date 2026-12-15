{{-- Applies the saved (or system) colour theme before first paint so the page never flashes the wrong theme. --}}
<meta name="color-scheme" content="light dark">
<script>
    (() => {
        const root = document.documentElement;

        root.classList.add('js');

        try {
            const stored = localStorage.getItem('roku-theme');

            root.classList.toggle('dark', stored ? stored === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches);
        } catch (error) {
            // Storage can be blocked; the system preference already applies through CSS defaults.
        }
    })();
</script>
