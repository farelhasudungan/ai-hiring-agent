<x-filament-panels::page>
    <x-filament::section heading="Alamat portal karier Anda" description="Setiap lowongan berstatus Open otomatis tampil di domain khusus perusahaan ini.">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="min-w-0 flex-1">
                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">URL Portal Karier</p>
                <a href="{{ $portalUrl }}" target="_blank" rel="noopener noreferrer" class="mt-1 inline-block break-all text-base font-medium text-primary-600 hover:underline dark:text-primary-400">
                    {{ $portalUrl }}
                </a>
            </div>
            <div class="flex items-center gap-2">
                <x-filament::button tag="a" :href="$portalUrl" target="_blank" rel="noopener noreferrer" color="gray" icon="heroicon-o-arrow-top-right-on-square">
                    Buka portal
                </x-filament::button>
            </div>
        </div>
    </x-filament::section>

    <x-filament::section heading="Identitas & Subdomain Perusahaan" description="Atur subdomain unik dan informasi publik yang tampil di halaman karier perusahaan Anda.">
        {{ $this->content }}
    </x-filament::section>
</x-filament-panels::page>
