<?php

namespace App\Livewire;

use App\Models\ChatSession;
use App\Models\User;
<<<<<<< HEAD
use App\Support\ChatMarkdown;
=======
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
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
 * `cancelProcessing()` is the explicit recovery path for every interruption.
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
        $this->resetTransientState();

        $this->dispatch('chat-session-activated', sessionId: $this->sessionId);
    }

    #[On('chat-new-requested')]
    public function newChat(): void
    {
        $this->sessionId = null;
        $this->resetTransientState();

        $this->dispatch('chat-session-activated', sessionId: null);
    }

    /**
     * Explicit escape hatch: clears the processing state even when the browser
     * transport died before it could report back.
     */
    public function cancelProcessing(): void
    {
        $this->resetTransientState();

        $this->dispatch('stream-cancelled');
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
     *
     * Ignored when nothing is in flight so a delayed callback cannot hijack a
     * conversation the user has already moved on from.
     */
    #[On('conversation-completed')]
    public function conversationCompleted(int $sessionId): void
    {
        if (! $this->isProcessing) {
            return;
        }

        $this->sessionId = $this->ownedSession($sessionId)->id;
        $this->resetTransientState();

        $this->dispatch('chat-sessions-refreshed');
        $this->dispatch('chat-session-activated', sessionId: $this->sessionId);
    }

    #[On('conversation-failed')]
    public function conversationFailed(?string $message = null): void
    {
        if (! $this->isProcessing) {
            return;
        }

        $this->isProcessing = false;
        $this->errorMessage = $message !== null && trim($message) !== ''
            ? Str::limit(trim($message), 200)
            : 'Permintaan gagal diproses. Silakan coba lagi.';
    }

    private function resetTransientState(): void
    {
        $this->isProcessing = false;
        $this->errorMessage = null;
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
<<<<<<< HEAD

        $displayMessages = $messages->map(function ($message) use (&$codeBlocks): array {
            if ($message->role === 'user') {
                return [
                    'id' => $message->id,
                    'role' => $message->role,
                    'text' => trim($message->content),
                    'segments' => [],
                    'languages' => [],
                ];
            }

            $messageCodeBlocks = [];
            $segments = [];

            foreach (CodeBlockExtractor::segments($message->content) as $segment) {
                if ($segment['type'] === 'code') {
                    $codeBlocks[] = ['message_id' => $message->id] + $segment;
                    $messageCodeBlocks[] = $segment;
                    $segments[] = [
                        'type' => 'code',
                        'index' => $segment['index'],
                        'label' => $segment['label'],
                        'lines' => $segment['lines'],
                    ];

                    continue;
                }

                $html = ChatMarkdown::toHtml($segment['text']);

                if ($html->toHtml() !== '') {
                    $segments[] = [
                        'type' => 'text',
                        'html' => $html,
                    ];
                }
            }

            return [
                'id' => $message->id,
                'role' => $message->role,
                'text' => '',
                'segments' => $segments,
                'languages' => array_values(array_unique(array_column($messageCodeBlocks, 'label'))),
=======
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
                'text' => $blocks === [] ? trim($message->content) : CodeBlockExtractor::textWithoutCode($message->content),
                'languages' => array_values(array_unique(array_column($blocks, 'label'))),
>>>>>>> 909817468844d1b770976988193e86bfd55fe033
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
