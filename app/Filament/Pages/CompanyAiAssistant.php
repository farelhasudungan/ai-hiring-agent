<?php

namespace App\Filament\Pages;

use App\Models\ChatSession;
use App\Models\Job;
use App\Models\User;
use App\Services\Hiring\CompanyAiChatService;
use App\Services\Hiring\CompanyHiringContextService;
use App\Services\Llm\Exceptions\LlmException;
use App\Support\ChatMarkdown;
use BackedEnum;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use DanHarrin\LivewireRateLimiting\WithRateLimiting;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\Rule;
use Throwable;

class CompanyAiAssistant extends Page
{
    use WithRateLimiting;

    protected static ?string $title = 'Asisten AI Rekrutmen';

    protected static ?string $navigationLabel = 'Asisten AI';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.company-ai-assistant';

    public ?int $sessionId = null;

    public ?int $selectedJobId = null;

    public string $prompt = '';

    public ?string $errorMessage = null;

    public ?string $lastModelUsed = null;

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof User && $user->company_id !== null;
    }

    public function mount(): void
    {
        $user = $this->currentUser();

        $latest = ChatSession::query()
            ->whereBelongsTo($user)
            ->latest('updated_at')
            ->first();

        $this->sessionId = $latest?->id;
    }

    public function newChat(): void
    {
        $this->sessionId = null;
        $this->errorMessage = null;
        $this->resetValidation();
    }

    public function selectSession(int $sessionId): void
    {
        $user = $this->currentUser();
        $session = ChatSession::query()->whereBelongsTo($user)->findOrFail($sessionId);

        $this->sessionId = $session->id;
        $this->errorMessage = null;
        $this->resetValidation();
    }

    public function useSuggestion(string $text, CompanyAiChatService $chatService): void
    {
        $this->prompt = trim($text);
        $this->sendMessage($chatService);
    }

    public function sendMessage(CompanyAiChatService $chatService): void
    {
        abort_unless(static::canAccess(), 403);

        $this->errorMessage = null;

        try {
            $this->rateLimit(15);
        } catch (TooManyRequestsException $exception) {
            $this->errorMessage = "Terlalu banyak permintaan. Coba lagi dalam {$exception->secondsUntilAvailable} detik.";

            return;
        }

        $user = $this->currentUser();
        $this->prompt = trim($this->prompt);

        $validated = $this->validate([
            'prompt' => ['required', 'string', 'max:1500'],
            'selectedJobId' => [
                'nullable',
                'integer',
                Rule::exists(Job::class, 'id')->where('company_id', $user->company_id),
            ],
        ], [
            'prompt.required' => 'Tulis pertanyaan terlebih dahulu.',
            'prompt.max' => 'Pertanyaan maksimal 1.500 karakter.',
            'selectedJobId.exists' => 'Lowongan yang dipilih tidak valid untuk perusahaan Anda.',
        ]);

        if ($this->sessionId !== null) {
            ChatSession::query()->whereBelongsTo($user)->findOrFail($this->sessionId);
        }

        try {
            $log = $chatService->ask(
                user: $user,
                prompt: $validated['prompt'],
                sessionId: $this->sessionId,
                jobId: $validated['selectedJobId'] ?? null,
            );

            $this->sessionId = $log->chat_session_id;
            $this->lastModelUsed = $log->model_used;
            $this->prompt = '';
        } catch (LlmException $exception) {
            $this->errorMessage = $exception->getMessage();
        } catch (Throwable $exception) {
            report($exception);
            $this->errorMessage = 'Asisten AI gagal memproses pertanyaan Anda. Silakan coba lagi.';
        }
    }

    /**
     * @return array{company_name: string, open_jobs: int, total_jobs: int, total_applications: int, scored_applications: int}
     */
    public function getMetricsProperty(): array
    {
        return app(CompanyHiringContextService::class)->summaryMetrics($this->currentUser());
    }

    /** @return Collection<int, Job> */
    public function getCompanyJobsProperty(): Collection
    {
        return Job::query()
            ->where('company_id', $this->currentUser()->company_id)
            ->orderBy('title')
            ->get(['id', 'title', 'status']);
    }

    /** @return Collection<int, ChatSession> */
    public function getSessionsProperty(): Collection
    {
        return ChatSession::query()
            ->whereBelongsTo($this->currentUser())
            ->latest('updated_at')
            ->limit(15)
            ->get(['id', 'title', 'updated_at']);
    }

    /**
     * @return list<array{id: int, role: string, text: string, html: ?HtmlString, created_at: string}>
     */
    public function getChatMessagesProperty(): array
    {
        if ($this->sessionId === null) {
            return [];
        }

        $session = ChatSession::query()
            ->whereBelongsTo($this->currentUser())
            ->find($this->sessionId);

        if (! $session) {
            return [];
        }

        return $session->messages()
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(fn ($message): array => [
                'id' => $message->id,
                'role' => $message->role,
                'text' => trim((string) $message->content),
                'html' => $message->role === 'assistant' ? ChatMarkdown::toHtml((string) $message->content) : null,
                'created_at' => $message->created_at?->format('H:i') ?? '',
            ])
            ->values()
            ->all();
    }

    /** @return list<string> */
    public function getSuggestedPromptsProperty(): array
    {
        return [
            'Berapa total lamaran yang masuk dan bagaimana sebaran statusnya?',
            'Siapa kandidat terbaik saat ini berdasarkan skor AI dan kriteria lowongan?',
            'Ringkas pengalaman, keahlian, dan pendidikan dari CV para pelamar.',
            'Bandingkan kelebihan dan hal yang perlu diverifikasi dari pelamar teratas.',
        ];
    }

    protected function currentUser(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->company_id !== null, 403);

        return $user;
    }
}
