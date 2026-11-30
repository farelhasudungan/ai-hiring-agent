<?php

namespace App\Livewire;

use App\Models\ChatSession;
use App\Models\User;
use App\Support\CodeBlockExtractor;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Roku recruitment workspace for the Secure LLM Chat API Hub.
 *
 * The component owns the selected session and the submission state. Token
 * streaming happens in the browser against the shared SSE endpoint
 * (POST /agentic-chat/stream), which persists the exchange atomically and then
 * reports back through the `conversation-completed` / `conversation-failed` events.
 */
class AgenticChatWorkspace extends Component
{
    #[Url(as: 'session', except: null)]
    public ?int $sessionId = null;

    public string $prompt = '';

    public bool $isProcessing = false;

    public ?string $errorMessage = null;

    /** Last accepted prompt, used by the in-workspace retry action. */
    public string $lastPrompt = '';

    public function mount(): void
    {
        if ($this->sessionId !== null) {
            $this->sessionId = $this->ownedSession($this->sessionId)->id;
        }
    }

    /**
     * Ownership is re-checked here: the id arrives from the sidebar event payload.
     */
    #[On('chat-session-selected')]
    public function selectSession(int $sessionId): void
    {
        $this->sessionId = $this->ownedSession($sessionId)->id;
        $this->errorMessage = null;
    }

    #[On('chat-new-requested')]
    public function newChat(): void
    {
        $this->sessionId = null;
        $this->errorMessage = null;
    }

    public function sendPrompt(): void
    {
        if ($this->isProcessing) {
            return;
        }

        $this->errorMessage = null;
        $this->resetErrorBag('prompt');

        $prompt = trim($this->prompt);
        $this->prompt = $prompt;

        $this->validate([
            'prompt' => ['required', 'string', 'max:1000'],
        ], [
            'prompt.required' => 'Prompt wajib diisi.',
            'prompt.string' => 'Prompt harus berupa teks.',
            'prompt.max' => 'Prompt tidak boleh lebih dari 1000 karakter.',
        ]);

        $this->lastPrompt = $prompt;
        $this->prompt = '';
        $this->isProcessing = true;

        $this->dispatch('stream-requested', prompt: $prompt, sessionId: $this->sessionId);
    }

    public function retryPrompt(): void
    {
        $this->prompt = $this->lastPrompt;
        $this->sendPrompt();
    }

    /**
     * Called from the browser once a streamed answer has been persisted.
     */
    #[On('conversation-completed')]
    public function conversationCompleted(int $sessionId): void
    {
        $this->sessionId = $this->ownedSession($sessionId)->id;
        $this->isProcessing = false;
        $this->errorMessage = null;

        $this->dispatch('chat-sessions-refreshed');
    }

    #[On('conversation-failed')]
    public function conversationFailed(?string $message = null): void
    {
        $this->isProcessing = false;
        $this->errorMessage = $message !== null && trim($message) !== ''
            ? Str::limit(trim($message), 200)
            : 'Permintaan gagal diproses. Silakan coba lagi.';
    }

    public function render(): View
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        $session = $this->sessionId !== null
            ? ChatSession::query()->whereBelongsTo($user)->find($this->sessionId)
            : null;

        // Newest 100 only, then chronological, so long conversations stay bounded.
        $messages = $session
            ? $session->messages()->latest('id')->limit(100)->get()->reverse()->values()
            : collect();

        $codeBlocks = [];
        $codeBlocksByMessage = [];

        foreach ($messages as $message) {
            if ($message->role !== 'assistant') {
                continue;
            }

            $blocks = CodeBlockExtractor::extract($message->content);

            if ($blocks === []) {
                continue;
            }

            $codeBlocksByMessage[$message->id] = $blocks;

            foreach ($blocks as $block) {
                $codeBlocks[] = ['message_id' => $message->id] + $block;
            }
        }

        $displayMessages = $messages->map(function ($message) use ($codeBlocksByMessage): array {
            $blocks = $codeBlocksByMessage[$message->id] ?? [];

            return [
                'id' => $message->id,
                'role' => $message->role,
                'text' => $blocks === [] ? $message->content : CodeBlockExtractor::textWithoutCode($message->content),
                'languages' => array_values(array_unique(array_column($blocks, 'label'))),
            ];
        });

        return view('livewire.agentic-chat-workspace', [
            'session' => $session,
            'messages' => $displayMessages,
            'log' => $session?->chatLogs()->latest('id')->first(),
            'codeBlocks' => $codeBlocks,
        ]);
    }

    protected function ownedSession(int $sessionId): ChatSession
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return ChatSession::query()
            ->whereBelongsTo($user)
            ->findOrFail($sessionId);
    }
}
