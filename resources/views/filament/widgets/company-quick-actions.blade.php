<x-filament-widgets::widget>
    <x-filament::section>
        <div class="roku-quick-card">
            <div class="roku-quick-info">
                <p class="roku-ai-eyebrow">PORTAL KARIER & AKSI CEPAT</p>
                <h3 class="roku-quick-title">{{ $companyName }}</h3>
                @if ($portalUrl && $portalHost)
                    <p class="roku-quick-sub">
                        Portal publik aktif di
                        <a href="{{ $portalUrl }}" target="_blank" rel="noopener noreferrer" class="roku-quick-link">
                            {{ $portalHost }} ↗
                        </a>
                    </p>
                @endif
            </div>

            <div class="roku-quick-actions">
                @if ($canCreateJob)
                    <a href="{{ $createJobUrl }}" class="fi-btn fi-color-primary">
                        + Buat lowongan
                    </a>
                @endif

                <a href="{{ $aiAssistantUrl }}" class="fi-btn fi-color-gray">
                    Tanya Asisten AI
                </a>

                <a href="{{ $applicationsUrl }}" class="fi-btn fi-color-gray">
                    Tinjau lamaran
                </a>

                @if ($canManagePortal)
                    <a href="{{ $portalSettingsUrl }}" class="fi-btn fi-color-gray">
                        Atur portal karier
                    </a>
                @endif
            </div>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
